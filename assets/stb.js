/*
 * Semantic Triple Builder: front end for the [semantic_triple_builder] shortcode.
 * Step 1 posts the brand name and page addresses to this site's REST endpoint, which asks Claude
 * to read those pages and write the triples. The checker and the step 3 prompt run in the browser.
 */
(function () {
	'use strict';
	var root = document.getElementById('stb-tool');
	if (!root) { return; }
	root.classList.add('stb-ready');
	var cfg = window.stbConfig || {};

	function $(sel) { return root.querySelector(sel); }
	function on(sel, ev, fn) { var el = $(sel); if (el) { el.addEventListener(ev, fn); } }
	function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
	function csvCell(s) { s = String(s == null ? '' : s); return /[",\n]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s; }
	function toCSV(rows) { return ['Subject,Predicate,Object,Category'].concat(rows.map(function (r) { return [r.s, r.p, r.o, r.c].map(csvCell).join(','); })).join('\n'); }
	function download(name, text) {
		var a = document.createElement('a');
		a.href = URL.createObjectURL(new Blob([text], { type: 'text/csv;charset=utf-8' }));
		a.download = name; document.body.appendChild(a); a.click();
		setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
	}
	function copy(text, btn) {
		var done = function () { var t = btn.textContent; btn.textContent = 'Copied!'; setTimeout(function () { btn.textContent = t; }, 1500); };
		if (navigator.clipboard) { navigator.clipboard.writeText(text).then(done, done); } else {
			var ta = document.createElement('textarea'); ta.value = text; document.body.appendChild(ta); ta.select();
			try { document.execCommand('copy'); } catch (e) {} ta.remove(); done();
		}
	}
	// The homepage is worked out from the About page's address (same site, root path).
	function homeOf(u) { try { var x = new URL(u); return x.protocol + '//' + x.host + '/'; } catch (e) { return ''; } }
	function pipes(rows) { return rows.map(function (r) { return [r.s, r.p, r.o, r.c].join(' | '); }).join('\n'); }
	function sentences(rows) { return rows.filter(function (r) { return r.s && r.p && r.o; }).map(function (r) { return r.s + ' ' + r.p + ' ' + r.o.replace(/\.$/, '') + '.'; }).join('\n'); }

	function renderTable(box, rows, flags) {
		var empty = $('#stb-empty-note');
		if (empty) { empty.hidden = !!rows.length; }
		if (!rows.length) { box.innerHTML = ''; return; }
		var h = '<div class="stb-table-wrap"><table class="stb-table"><thead><tr><th>Subject</th><th>Predicate</th><th>Object</th><th>Category</th>' + (flags ? '<th>Check</th>' : '') + '</tr></thead><tbody>';
		rows.forEach(function (r, i) {
			var f = flags ? flags[i] : null;
			h += '<tr' + (f && f.length ? ' class="stb-flagged"' : '') + '><td>' + esc(r.s) + '</td><td>' + esc(r.p) + '</td><td>' + esc(r.o) + '</td><td>' + esc(r.c) + '</td>' +
				(flags ? '<td>' + (f.length ? '<ul>' + f.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>' : '<span class="stb-ok">&#10003; Looks good</span>') + '</td>' : '') + '</tr>';
		});
		box.innerHTML = h + '</tbody></table></div>';
	}

	// Flags the most common triple mistakes.
	function check(r, brand) {
		var f = [];
		brand = (brand || '').trim().toLowerCase();
		if (!r.s || !r.p || !r.o) { f.push('Missing a subject, predicate or object.'); }
		if (/[()]/.test(r.s)) { f.push('The subject has parentheses, which usually means two subjects. Use one entity per triple.'); }
		if (/\s(by)$/i.test(r.p) || /^(was|were|is|are|has been|have been)\s+\w+(ed|en)\b/i.test(r.p)) { f.push('Passive predicate ("was developed by"). Flip it so the subject acts.'); }
		if (r.p.split(/\s+/).length > 4) { f.push('Long predicate. Keep it to a short verb or verb phrase.'); }
		if (/,|;|\sand\s|\s&\s/.test(r.o)) { f.push('The object may hold more than one fact. Split it into separate triples.'); }
		if (brand && r.s && r.s.toLowerCase() !== brand) { f.push('The subject isn\'t the brand name. That\'s fine for related entities, but check it\'s intentional.'); }
		if (!r.c) { f.push('No category.'); }
		return f;
	}

	var generated = [];
	var form = $('#stb-form');
	var hasPrompt = !!$('#stb-prompt');
	function setStatus(html, kind) {
		var s = $('#stb-status'); s.innerHTML = html; s.className = 'stb-status' + (kind ? ' stb-status-' + kind : ''); s.hidden = !html;
	}
	var fallback = hasPrompt ? ' In the meantime, you can <a href="#stb-step-prompt">use the prompt below with your own AI assistant</a>.' : '';

	form.addEventListener('submit', function (e) {
		e.preventDefault();
		if (!form.reportValidity()) { return; }
		var btn = $('#stb-generate'), brand = $('#stb-name').value.trim();
		btn.disabled = true;
		setStatus('<span class="stb-spinner" aria-hidden="true"></span> Reading your pages and writing your triples. This usually takes under a minute&hellip;', 'busy');
		renderTable($('#stb-results'), [], null); $('#stb-result-actions').hidden = true;
		fetch(cfg.endpoint, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': cfg.nonce || '' },
			body: JSON.stringify({ brand: brand, about: $('#stb-about').value.trim(), main: $('#stb-main').value.trim(), other: $('#stb-other').value.trim(), website2: $('#stb-website2').value })
		}).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); }).then(function (res) {
			btn.disabled = false;
			if (!res.ok || !res.j || !res.j.triples) {
				var msg = (res.j && res.j.message) ? res.j.message : 'Something went wrong. Please try again later.';
				// WordPress rejects an expired security token before the plugin sees the request.
				if (res.j && (res.j.code === 'rest_cookie_invalid_nonce' || res.j.code === 'rest_forbidden')) { msg = 'Your session expired. Please refresh the page and try again.'; }
				setStatus(esc(msg) + fallback, 'error');
				return;
			}
			generated = res.j.triples.map(function (t) { return { s: t.subject, p: t.predicate, o: t.object, c: t.category }; });
			renderTable($('#stb-results'), generated, generated.map(function (r) { return check(r, brand); }));
			$('#stb-result-actions').hidden = !generated.length;
			setStatus(generated.length + ' triples for ' + esc(brand) + '. Review them, keep the best, and get rid of the rest.', 'done');
			updatePrompt();
		}).catch(function () {
			btn.disabled = false;
			setStatus('We couldn&rsquo;t reach the triple builder. Please try again later.' + fallback, 'error');
		});
	});
	on('#stb-csv', 'click', function () { download('semantic-triples.csv', toCSV(generated)); });
	on('#stb-copy', 'click', function (e) { copy(pipes(generated), e.currentTarget); });
	on('#stb-sentences', 'click', function (e) { copy(sentences(generated), e.currentTarget); });

	// Step 3: a prompt for the visitor's own AI assistant.
	function promptText() {
		var name = $('#stb-name').value.trim() || '{business}';
		var noun = $('#stb-products') && $('#stb-products').checked ? 'products' : 'services';
		var about = $('#stb-about').value.trim();
		var urls = [homeOf(about), about, $('#stb-main').value.trim(), $('#stb-other').value.trim()].filter(Boolean);
		return 'Generate semantic triples that describe ' + name + '.' + (urls.length ? ' Learn about the business from these pages: ' + urls.join(', ') + '.' : '') +
			' Provide 5-10 each for ' + name + ' ' + noun + ', audience, value propositions and differentiators.' +
			' Use the format Subject | Predicate | Object, where the subject is ' + name + ', the predicate is a short verb, and the object is a single thing.' +
			' First, provide one example for each so I can verify that you understand the request.' +
			' Once confirmed, provide them all in a single .CSV file with the following columns: Subject, Predicate, Object, Category. An example category is "value propositions".';
	}
	function updatePrompt() {
		if (!hasPrompt) { return; }
		var t = promptText();
		$('#stb-prompt').textContent = t;
		$('#stb-open-claude').href = 'https://claude.ai/new?q=' + encodeURIComponent(t);
		$('#stb-open-chatgpt').href = 'https://chatgpt.com/?q=' + encodeURIComponent(t);
	}
	if (hasPrompt) {
		form.addEventListener('input', updatePrompt);
		on('#stb-products', 'change', updatePrompt);
		on('#stb-copy-prompt', 'click', function (e) { copy(promptText(), e.currentTarget); });
		updatePrompt();
	}
})();
