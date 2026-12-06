<?php
/*
 * Semantic Triple Builder: example settings for wp-config.php
 *
 * Copy the lines you need into your site's wp-config.php, above the line that says
 * "That's all, stop editing!". Don't copy this file into the plugin folder or commit it
 * with a real key in it.
 *
 * Everything except the API key can also be set in wp-admin under
 * Settings > Semantic Triple Builder. A constant here always wins over that page.
 */

// REQUIRED: your Anthropic API key, from https://console.anthropic.com (Settings > API keys).
// Alternatively, set the ANTHROPIC_API_KEY environment variable on the server.
define( 'STB_ANTHROPIC_API_KEY', 'PASTE-YOUR-KEY-HERE' );

// OPTIONAL: spending limits. Defaults shown.
define( 'STB_PER_VISITOR_DAILY', 1 );   // Reports each visitor can run per day. 0 = no per-visitor limit.
define( 'STB_DAILY_RUNS', 50 );         // Runs per day across the whole site.
define( 'STB_DAILY_USD', 5 );           // Estimated spend per day across the whole site, in US dollars.
define( 'STB_EXEMPT_ADMINS', true );    // Logged-in admins skip the per-visitor limit (they still count toward the daily caps).

// OPTIONAL: model and prices (per million tokens, used only to estimate spend). Defaults shown.
define( 'STB_MODEL', 'claude-sonnet-5-5' );
define( 'STB_PRICE_INPUT_PER_MTOK', 2 );
define( 'STB_PRICE_OUTPUT_PER_MTOK', 10 );

// OPTIONAL: hosting. Which server value holds the visitor's real IP address.
//   'REMOTE_ADDR'           no proxy or CDN in front of the site (default)
//   'HTTP_CF_CONNECTING_IP' site is behind Cloudflare
//   'HTTP_X_FORWARDED_FOR'  site is behind another proxy, load balancer or managed host
//   'HTTP_X_REAL_IP'        some Nginx setups
define( 'STB_IP_HEADER', 'REMOTE_ADDR' );

// OPTIONAL: privacy and display. Defaults shown.
define( 'STB_KEEP_LOG', true );         // Keep brand, domain, tokens and cost for the last 300 runs.
define( 'STB_SHOW_PROMPT', true );      // Show step 3, the prompt visitors can use with their own AI assistant.
