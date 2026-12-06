# Semantic Triple Builder (WordPress plugin)

A free tool you can put on any WordPress page. A visitor enters a brand name and a few page addresses, and Claude (Anthropic's AI) reads those pages and writes a list of semantic triples for the brand's voice documentation: short Subject, Predicate, Object statements like *Acme Analytics | offers | inventory forecasting*. The results are checked for common mistakes and can be downloaded as a CSV.

The method is based on the article [How (and Why) to Create a List of Semantic Triples for Your Brand Voice Documentation](https://www.linkedin.com/pulse/how-why-create-list-semantic-triples-your-brand-voice-sizemore-8pjbc/) and published on [eSizemore.com/semantic-triple-builder](https://esizemore.com/semantic-triple-builder/) by Everett Sizemore.

## What you need to provide

| What | Required? | Where it goes |
|---|---|---|
| **An Anthropic API key** | Yes | `wp-config.php` (recommended), the `ANTHROPIC_API_KEY` environment variable, or Settings > Semantic Triple Builder |
| **Spending limits** | No, but check the defaults | `wp-config.php` or the settings page. Defaults: 1 report per visitor per day, 50 runs and $5 a day site-wide |
| **Hosting details** | Usually no | If your site is behind Cloudflare, a proxy or a managed host, choose which header holds the visitor's IP (see [Hosting](#hosting)) |
| **A page with the shortcode** | Yes | Add `[semantic_triple_builder]` to any page |

Every setting is listed, with its default, in [`config-example.php`](config-example.php). Once the plugin is active, **Settings > Semantic Triple Builder** shows a setup checklist with a green tick or a red cross for each item, so you can see what's still missing.

## Requirements

- WordPress 6.4 or later
- PHP 8.1 or later
- Your server must be able to make outgoing HTTPS requests to `api.anthropic.com`
- A run usually takes 30 to 90 seconds. Your host must let a request run that long (see [Hosting](#hosting))

## Setup

### 1. Install the plugin

**Easiest:** download `semantic-triple-builder.zip` from this repository's [Releases](../../releases) page, then in wp-admin go to Plugins > Add New > Upload Plugin. The release zip already includes the Anthropic PHP SDK.

**From source:** copy this repository into `wp-content/plugins/semantic-triple-builder/`, then in that folder run:

```
composer install --no-dev
```

That creates the `vendor/` folder the plugin needs. Then activate the plugin under Plugins.

### 2. Add your Anthropic API key

1. Sign in at [console.anthropic.com](https://console.anthropic.com), open Settings > API keys and create a key. You'll need to add a payment method or credits under Billing.
2. Add the key to `wp-config.php`, above the line that says "That's all, stop editing!":

   ```php
   define( 'STB_ANTHROPIC_API_KEY', 'your key here' );
   ```

   If you can't edit `wp-config.php`, paste the key into Settings > Semantic Triple Builder instead. It's then stored in the WordPress database, which is less safe: anyone with database access or a database backup can read it.

**Never put your key in the plugin's files, in this repository, or in a page.** The key only ever lives on your server. Visitors' browsers talk to your site, and your site talks to Anthropic.

### 3. Set your spending limits

Each run costs roughly 5 to 15 US cents, depending on the size of the pages read, with the default model (Claude Sonnet 5.5). The plugin has three limits, all adjustable:

| Setting | Constant | Default | What it does |
|---|---|---|---|
| Reports per visitor per day | `STB_PER_VISITOR_DAILY` | `1` | 0 turns the per-visitor limit off |
| Runs per day, whole site | `STB_DAILY_RUNS` | `50` | Visitors are told to come back tomorrow once it's reached |
| Spend cap per day (USD) | `STB_DAILY_USD` | `5` | Estimated from the tokens each run uses |
| Admins skip the per-visitor limit | `STB_EXEMPT_ADMINS` | `true` | Admin runs still count toward the daily caps |

The spend cap is an estimate based on the prices in settings (`STB_PRICE_INPUT_PER_MTOK`, `STB_PRICE_OUTPUT_PER_MTOK`). If you change the model, update those prices from [anthropic.com/pricing](https://www.anthropic.com/pricing).

**Also set a monthly spend limit in the Anthropic Console** (Settings > Limits). That's the hard backstop if anything in WordPress goes wrong.

Days reset at midnight UTC.

### 4. Add the tool to a page

Create or edit a page and add the shortcode, for example with a Shortcode block:

```
[semantic_triple_builder]
```

Publish the page. Admins who view it before setup is finished see a yellow note saying what's missing; visitors don't.

## Hosting

**Visitor IP behind a proxy or CDN.** The per-visitor limit uses the visitor's IP address. If your site sits behind Cloudflare, a load balancer or a managed host's proxy, every visitor can look like they share one IP, so the first visitor of the day would use up everyone's free report. Set `STB_IP_HEADER` (or "Visitor IP comes from" on the settings page):

| Your setup | Use |
|---|---|
| Nothing in front of the site | `REMOTE_ADDR` (default) |
| Cloudflare | `HTTP_CF_CONNECTING_IP` |
| Another proxy, load balancer or managed WordPress host | `HTTP_X_FORWARDED_FOR` |
| Some Nginx setups | `HTTP_X_REAL_IP` |

With `HTTP_X_FORWARDED_FOR`, the plugin uses the last address in the header, the one your proxy added. Only pick a forwarded header if your site really is behind that proxy: otherwise visitors can fake it to get around the per-visitor limit. The site-wide caps still hold either way. If you're not sure, ask your host which header carries the client IP.

**Request time limits.** The plugin asks PHP for up to 180 seconds per run. Some hosts, proxies and CDNs cut requests off sooner (Cloudflare's free plan stops at 100 seconds). If visitors see "We couldn't reach the triple builder" after about a minute, ask your host to allow longer requests to `/wp-json/semantic-triple-builder/v1/triples`.

**Page caching.** The form includes a WordPress security token (a nonce) that expires after a day or so. If a caching plugin or your host caches the page for longer than that, visitors will see "Your session expired". Exclude the tool's page from page caching, or set its cache lifetime under 12 hours.

**Bot protection.** Some hosts and firewalls challenge or block requests to `/wp-json/`. If the tool fails for visitors but works for you while logged in, check that the endpoint isn't blocked for logged-out visitors.

## What gets sent and stored

- The brand name and page addresses are sent to Anthropic's API. Claude fetches those pages with Anthropic's web fetch tool, only from the domains entered.
- With logging on (`STB_KEEP_LOG`, the default), the site keeps the brand name, domain, token counts, estimated cost and outcome of the last 300 runs in the `stb_log` option. The privacy note under the form changes to match the setting.
- The per-visitor limit stores a hashed IP address in a transient for one day.
- Deleting the plugin from wp-admin removes its settings, log and counters.

Some websites block Anthropic's crawler. The tool tells the visitor when that happens instead of failing silently.

## Customizing

- **Look:** the styles in `assets/stb.css` are deliberately plain. Change the CSS variables at the top of the file (accent color, borders, radius), or override any `.stb` rule from your theme.
- **Instructions to Claude:** filter `stb_system_prompt` to change the prompt.

  ```php
  add_filter( 'stb_system_prompt', function ( $prompt ) {
      return $prompt . "\n5. Write in British English.";
  } );
  ```

- **Step 3 prompt:** turn off the "use your own AI assistant" section with `STB_SHOW_PROMPT` set to `false`.

## Releasing a new version

Push a tag such as `v1.0.1`. The GitHub Action in `.github/workflows/release.yml` builds `semantic-triple-builder.zip` with the `vendor/` folder included and attaches it to a release.

## License

MIT. See [LICENSE](LICENSE).
