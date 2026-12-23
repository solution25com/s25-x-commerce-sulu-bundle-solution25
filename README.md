# X-Commerce AI Shopping Assistant for Sulu 3

Sulu bundle by solution25 that connects a website to [X-Commerce](https://x-commerce.io) and shows the AI assistant
(default name "Mia"): a chat window, an "Ask Mia" hint in the site search, assistant tools that read the site's
content and products, and a contact form the assistant can open for the visitor. All conversations run on X-Commerce;
the site places the widget, answers the tool calls and connects with its shop key.

| | |
|---|---|
| Bundle | `Solu1\XCommerceSulu\XCommerceSuluBundle`, Composer package `solution25/x-commerce-sulu-bundle` |
| Sulu | 3.0, Symfony 7.4 or 8.x |
| PHP | 8.2 or newer, with `ext-sodium` |
| Tested on | the Sulu skeleton (Symfony 7.4, PHP 8.4; demo shop "Bean & Brew") and one-website / ProfiHost (Symfony 8.1, PHP 8.5) |

The Shopware plugin (`solution25/x-commerce-shopware`) is the sister project; both ship the same widget
(`public/widget.js`) and the same tool endpoint shapes, so X-Commerce talks to both the same way.

## What the visitor sees

| Frame | What the visitor sees | Where it comes from |
| --- | --- | --- |
| W1 | "Frag Mia" button, bottom right | Widget, every site |
| W2 | Small chat window in the corner | Widget, every site |
| W3 | "Mit Mia suchen" in the site's own search field, plus "Mia fragen: „…"" above the results | Widget attaches to the search input it finds; can be turned off per webspace |
| W4 | Large chat over the blurred page, opened from the search | Widget, every site |

On phones (≤ 640 px) the chat fills the screen. Product cards (from product pages) have a **View** button only:
Sulu has no cart, so there is no **Add to cart**.

The bundle adds **one script tag** before `</body>`:

```html
<script src="/bundles/xcommercesulu/widget.js" data-solu1-x-commerce data-api="https://x-commerce.io/api/chat/v1"
        data-shop-key="…" data-locale="en" data-webspace="example" data-site-name="Example" data-name="Mia"
        data-search="auto" data-assets="/bundles/xcommercesulu/" data-public-page="1"
        data-tools="/x-commerce/tools" data-tool-features="contact" async></script>
```

The tag is the same for every visitor of a page (it depends only on the webspace and locale), so it is safe in
Sulu's HTTP cache and Varnish. It is skipped in the Sulu admin, the admin preview, non-HTML responses and error pages.

## Installation

```bash
composer require solution25/x-commerce-sulu-bundle
bin/console doctrine:migrations:migrate     # table xc_webspace_settings and its consent columns
bin/console assets:install
```

Register the routes. The first file holds the website routes (tool endpoints and the token-protected Tool API),
the second the admin API behind the Sulu admin login:

```yaml
# config/routes/x_commerce_sulu.yaml
x_commerce_sulu:
    resource: '@XCommerceSuluBundle/config/routes.php'

x_commerce_sulu_admin:
    resource: '@XCommerceSuluBundle/config/routes_admin.php'
    prefix: /admin/api
```

The admin screen (**Settings › X-Commerce**) is a React view, so it has to be part of the project's admin build:

```bash
# assets/admin/package.json, "dependencies":
#   "sulu-x-commerce-bundle": "file:../../vendor/solution25/x-commerce-sulu-bundle/assets/admin"
# assets/admin/app.js:
#   import 'sulu-x-commerce-bundle';
cd assets/admin && npm install && npm run build
```

Rebuild it after updating the bundle when `assets/admin` changed (npm may copy `file:` dependencies into
`node_modules`, so run `npm install` again first). The build needs a few GB of memory; build on the host if the
container is too small.

Updating an existing installation needs only the migrations; they are additive (new nullable columns), so sites that
never save the new settings keep their behaviour.

Sites that installed the first version (namespace `Solution25\XCommerceSulu`) need two steps before the migrations:

1. In `config/bundles.php`, replace `Solution25\XCommerceSulu\XCommerceSuluBundle::class` with
   `Solu1\XCommerceSulu\XCommerceSuluBundle::class`.
2. Move the recorded migration to the new name, so Doctrine does not run it again:

   ```bash
   bin/console x-commerce:rename-migration
   ```

   It compares the exact names with bound parameters, so it works the same on every database. It renames the old
   entry, removes it when the new name was already recorded (for example after a migrate run before this step), and
   does nothing when there is no old entry. Use `--table` when the migrations table has another name.

Then run `bin/console doctrine:migrations:migrate`.

## Permissions

The admin screen and its actions use the Sulu permission **Settings › X-Commerce** (`sulu.settings.x_commerce`) in
**Settings › User roles**: *View* opens the screen, *Add* runs the connection test, *Edit* saves and *Delete*
disconnects. Users without *View* do not see the menu entry.

**After installing or updating, tick this permission for the roles that manage X-Commerce.** Sulu does not grant new
permissions automatically, so until then even administrators see "You do not have permission". **Disconnect** removes the shop key and signing secret of
the selected webspace; its other settings stay.

## Setup

Open **Settings › X-Commerce** in the Sulu admin.

1. **Connection**: choose the webspace, paste the shop key from X-Commerce (*Shops › your shop › Connect*), click
   **Pair and test connection**, then **Save**. A new key is saved only when X-Commerce accepts it for this site.
2. **Website widget**: the options below.

| Setting | Default | What it does |
|---|---|---|
| Show the assistant on this webspace | on | Per webspace. Off: no widget, and the tool endpoints answer 404. |
| Load only after cookie consent | off | See *Cookie consent* below. Off by default so existing sites keep working. |
| Consent cookie | `x-commerce-chat` | Cookie the widget waits for when consent is required. |
| Exclude paths | none | Path prefixes the assistant never searches or reads, e.g. `/intern`. |

Saved values (table `xc_webspace_settings`) win over `config/packages/x_commerce_sulu.yaml`; what was never saved comes
from there, and deleting the row goes back to it. After saving, the page cache is cleared when Sulu's cache manager
supports it. The page templates, the form mapping and the contact form switches on the screen are not saved yet.

### Where the shop key is stored

Per webspace, encrypted with libsodium XChaCha20-Poly1305 (bound to the webspace) plus a sha256 hash, with the
encryption key outside the database:

```yaml
x_commerce_sulu:
    encryption_key: '%env(default::XC_ENCRYPTION_KEY)%'   # openssl rand -base64 32; empty: derived from APP_SECRET
```

Changing the encryption key (or APP_SECRET without one) makes saved keys unreadable; the site then falls back to the
configuration until the key is saved again. The shop key is not a password: the widget sends it from the browser and
X-Commerce only accepts it from the shop's allowed domains. Encryption protects database dumps and backups.

### Cookie consent

Sulu has no cookie banner of its own. With **Load only after cookie consent** on, the widget gets
`data-consent-cookie="<cookie>"` and waits until that cookie is set (any value except empty or `0`). Until then:

- the assistant and the search hint are not shown,
- nothing is stored in the browser,
- nothing is sent to X-Commerce.

Let the site's consent tool set the cookie (e.g. a "Chat assistant" entry), or let it tell the widget directly:

```js
document.dispatchEvent(new CustomEvent('x-commerce:consent', { detail: true }));   // starts at once, no reload
document.dispatchEvent(new CustomEvent('x-commerce:consent', { detail: false }));  // deletes visitor ID and chat, reloads
```

The event is not remembered: on the next page the widget again waits for the cookie (or the event). A consent tool
withdrawing consent should remove its cookie before dispatching `false`.

The same can be set in the configuration (`consent.required`, `consent.cookie`, also per webspace). For
consentmanager.net there is `consent.cmp_vendor`: the script tag is then blocked (`type="text/plain"`) until the CMP
releases it.

### Connection test

**Pair and test connection** (and opening the screen with a saved key) runs four steps for the selected webspace
(`POST /admin/api/x-commerce/connection?webspace=…`):

| Step | Checks |
|---|---|
| Paired with X-Commerce | X-Commerce accepts the shop key from this site's domain (heartbeat, same as `bin/console x-commerce:heartbeat`). |
| Signed callback from X-Commerce | Not offered by X-Commerce yet; shown as skipped. |
| Content readable | Per language: published (live) pages, how many of them Sulu's website search index holds (the assistant reads the index), and how many product pages there are. Red without published pages or with an empty index, amber when the index is behind (`bin/console cmsig:seal:reindex`). |
| Website ready | The webspace has a URL in this environment, the assistant is switched on, a shop key is saved (and the pasted one is the saved one), the homepage loaded from the server really contains the widget script with this key (catches layout and cache problems), consent mode, and the tool endpoints answer. |

Problems are shown in amber (needs attention) or red (broken) with the reason; the summary lists the steps that need
attention. Each site check returns `{level: ok|warn|bad, detail}` (`src/Connection/SiteChecks.php`).

## Assistant tools

### Tool endpoints (widget and chat engine)

Like the Shopware plugin's storefront routes: on the site's own domain, without login or token, JSON, never cached
(`Cache-Control: no-store, private`, `X-Robots-Tag: noindex, nofollow`). They answer only when the assistant is
switched on for the webspace of the request's domain and a shop key exists (else `404 {"error": "not_enabled"}`).
Webspace and language come from the request like the widget's (Sulu's request analyzer); `?locale=` picks another
language of the webspace.

The site also checks which actions the published assistant may use: before every call it asks X-Commerce for the
assistant's settings (`GET {api}/shops/{key}/config`, kept for 60 seconds). An action that is switched off answers
`403 {"error": "not_allowed"}`; when X-Commerce gives no answer, every action answers
`503 {"error": "assistant_unavailable"}`. Wrong input (a list instead of text, a `limit` outside 1–6) answers
`400 {"error": "invalid_input", "field": …}`.

| Tool (X-Commerce) | Runs | Endpoint | What the visitor sees |
|---|---|---|---|
| `findProducts` | server | `GET /x-commerce/tools/products?query=&limit=` | Product cards with **View** |
| `answerQuestions` | server | `GET /x-commerce/tools/shop-info` | Answer based on the site's facts and information pages |
| `contactForm` | browser | `POST /x-commerce/tools/contact` | A form; the request goes through the bundle's lead flow |
| `handover` | browser | none | The contact form when it is offered, otherwise a pointer to the site's contact page |
| `addToCart`, `checkout`, `lookUpOrders` | – | not offered | Sulu has no cart or orders (`data-tool-features="contact"`) |

**Products** (`findProducts`): pages with one of the `products.templates` (default `product`). With a query, Sulu's
website search index finds them (its relevance order); an empty query lists all product pages in page tree order.
Only live pages visitors can see are used (the index has no drafts and no access-protected pages; `exclude_paths` are
left out). `limit` is 1–6, default 4. Sites without product pages answer with an empty list.

```json
{"query": "decaf", "products": [{"id": "01a25f4e-…", "name": "Swiss Water Decaf", "priceCents": 1390,
  "currency": "EUR", "url": "https://…/coffee/swiss-water-decaf", "imageUrl": "https://…", "available": true,
  "stock": "Only a few left", "productNumber": "BB-1004", "description": "Decaffeinated without chemicals."}]}
```

Mapping from the page (property names configurable under `products.properties`): `price` is text such as `14.90`,
`14,90 €` or `1.234,50` and becomes `priceCents`, with `products.currency`; `stock` is text: "Out of stock", "Sold
out", "Ausverkauft", "nicht lieferbar" and similar mean `available: false`, anything else (or no text) `true`, and the
text is kept in `stock` (a plain number becomes a number, `0` is unavailable); `sku` becomes `productNumber`; the first
non-empty of `teaser`, `description` (markup removed, 300 characters) becomes `description`; `imageUrl` comes from the
`image` media property or the page's search index image (format `sulu-400x400`). Keys without a value are left out
(a page without a readable price has no `priceCents`).

**Shop info** (`answerQuestions`): the `site_info` tool's result in the Shopware shape where it fits:

```json
{"shopName": "Bean & Brew", "email": "info@example.com", "phone": "+49 30 1234567", "address": "…",
 "openingHours": "Mo–Fr 9–17 Uhr", "url": "https://…/", "currency": "EUR", "locale": "en", "languages": ["en"],
 "facts": {"contact_email": "…", "phone": "…", "opening_hours": "…"}, "contactRequests": true, "products": 18,
 "pages": [{"title": "Shipping & returns", "url": "https://…/shipping", "text": "Free shipping in Germany from 39 EUR…"}],
 "platform": "sulu"}
```

`email`, `phone`, `address`, `openingHours` come from the published `facts` (`contact_email`, `phone`, `address`,
`opening_hours`). `currency` only appears when there are product pages. `pages` holds up to six information pages
with their text (1,200 characters): the paths in `shop_info.pages`, or, when empty, pages whose address or title
mentions shipping, delivery, returns, payment, FAQ, about, contact, imprint or terms (in English or German). Their text
comes from the live page data, so it is there even when the template does not tag it as a search field. Shipping
costs and similar answers therefore come from the site's own pages.

**Contact** (`contactForm`): body `{name, email, phone, message, subject, privacy}` as JSON (other content types get
415, so a plain cross-site form cannot post it). `privacy` must be `true`: the visitor ticks the agreement in the form,
otherwise the answer is `422 {"error": "invalid", "fields": ["privacy"]}`. It runs the `contact_form_submit` tool, so it behaves like it: the lead is
dispatched as `LeadSubmittedEvent`, e-mailed to `leads.recipient` (Reply-To is the visitor) and passed to the
project's listeners, with the same limits (3 per e-mail address and 60 per site per hour). `subject` becomes the
topic, the page address comes from `Referer`. Answers:

| Status | Body |
|---|---|
| 204 | sent; the reference is in the `X-Contact-Reference` header |
| 422 | `{"error": "invalid", "fields": ["name", "email", "message"]}` (form field names) |
| 429 | `{"error": "rate_limited", "message": "…"}` |
| 503 | `{"error": "unavailable", "message": "…"}`: no recipient and no listener |
| 404 | `{"error": "not_enabled", …}`: assistant off, no key, or `contact_form_submit` in `tools.disabled` |

The widget offers the contact form only when contact requests reach someone (a recipient or a listener) and
`contact_form_submit` is not disabled; otherwise `data-tools` is left out.

### What the widget does with `tool_result`

The chat stream's `tool_result` events (`{tool, status, data}`):

| `tool` | `data` the widget uses | On Sulu |
|---|---|---|
| `findProducts` | `products: [{id, name, priceCents, currency, url, imageUrl, available}]` | Cards with **View** |
| `contactForm` | `subject`, `request` (prefills the message) | Form, sent to `/x-commerce/tools/contact` |
| `handover` | none | Note |
| `addToCart`, `checkout`, `lookUpOrders` | `productId`, `quantity` / none | Ignored (`cart` and `orders` are not in `data-tool-features`) |

### Tool API (MCP-shaped, token)

For the assistant's backend or an MCP server: four tools with MCP shape (name, description, JSON Schema input,
read-only hint). They only see what visitors can see: live pages from Sulu's `website` search index, without
access-protected pages and without `exclude_paths`. This API is unchanged and separate from the endpoints above.

| Tool | Reads only | What it does |
| --- | --- | --- |
| `site_info` | yes | Site name, address, languages, published `facts`, page count, whether contact requests work |
| `content_search` | yes | Full-text search, 1–10 results with id, title, full address and excerpt |
| `page_read` | yes | Text of one page by id or address, at most 8,000 characters (`truncated` says when cut) |
| `contact_form_submit` | no | Sends a contact request; needs name, e-mail, message and `consent: true`; returns a reference |

Off (404) until `api.token` is set; every call needs `Authorization: Bearer <token>`.

```text
GET  /x-commerce/api/v1/status          health check, versions, sites, tool names
GET  /x-commerce/api/v1/tools           tool list (MCP tools/list shape)
POST /x-commerce/api/v1/tools/{name}    {"arguments": {...}, "webspace": "…", "locale": "…"}
```

`webspace` and `locale` are optional: the domain's webspace and language are used, or the only enabled webspace.
Answers are `{tool, webspace, locale, result}`; errors are `{error: {reason, message, details?}}` with
`invalid_arguments` (422), `unknown_tool` (404), `unknown_site` (422), `not_found` (404), `rate_limited` (429) or
`unavailable` (503).

On the console, without a token:

```bash
bin/console x-commerce:tool                                        # list
bin/console x-commerce:tool content_search '{"query":"backup"}' -w profihost
bin/console x-commerce:tool page_read '{"url":"/kontakt"}' -w profihost -l de
```

Own tools: implement `Solu1\XCommerceSulu\Tool\ToolInterface` as a service; it is picked up automatically.
Own lead delivery (CRM, Zendesk, a Sulu form): listen to `LeadSubmittedEvent` and call `markHandled()`.

## What the widget sends

When a chat starts: the language, the page path without query or fragment, and a random visitor ID
(`POST {api}/shops/{key}/conversations`). With every message: the text and, on a product page, the product's name and
ID (`productPage`). Nothing about the visitor is in the page or sent to X-Commerce, so cached pages are the same for
every visitor.

## Website widget

`public/widget.js` is a dependency-free web component (`<solu1-x-commerce-chat>`, Shadow DOM), the same file as in
the Shopware plugin. Attributes of the script tag (`data-solu1-x-commerce`):

| Attribute | Meaning |
|---|---|
| `data-api` | X-Commerce chat API address |
| `data-shop-key` | Shop key of the webspace |
| `data-locale`, `data-webspace`, `data-site-name`, `data-name` | Language, webspace, site name, assistant name until X-Commerce answers |
| `data-search` | `auto`, `off` or a CSS selector: the search field hint |
| `data-assets` | Base address of the widget's fonts and media |
| `data-consent-cookie` | Cookie that must be set before the widget starts (only when consent is required) |
| `data-tools` | Base address of the tool endpoints (`/x-commerce/tools`); left out when no tool is offered |
| `data-tool-features` | What the endpoints support: `contact` on Sulu |
| `data-public-page` | `1`: the page's path may be sent (website pages are public content) |

### Placing it yourself

```twig
{{ x_commerce_widget() }}   {# usually right before </body>; automatic injection is then skipped #}
```

Any frontend (Vue, React, plain JS) can open the chat:

```js
window.Solu1XCommerce.open({ query: 'managed server', mode: 'full' }); // 'panel' = small window
window.Solu1XCommerce.close();
window.Solu1XCommerce.ask('decaf coffee');

// Before the async script has loaded, queue calls:
window.Solu1XCommerce = window.Solu1XCommerce || { q: [] };
window.Solu1XCommerce.q.push(['open', { query: 'hosting' }]);
```

Search field detection when `selector` is empty, first visible match wins: `form[role=search] input`,
`input[type=search]`, `form input[name=q|query|search|s]`. If nothing matches, only the corner chat shows.

### Theming

The widget lives in a Shadow DOM, so site CSS cannot break it. Colours and font are CSS variables:

```css
solu1-x-commerce-chat {
  --xc-accent: #1c1917;      /* user bubbles, buttons */
  --xc-on-accent: #ffffff;
  --xc-ink: #1c1917;
  --xc-line: #e7e5e4;
  --xc-soft: #f5f5f4;
  --xc-font: 'Your Font', sans-serif;  /* default: Geist, shipped with the bundle */
}
```

## Configuration

```yaml
# config/packages/x_commerce_sulu.yaml
x_commerce_sulu:
    enabled: true
    auto_inject: true          # false: place it yourself with {{ x_commerce_widget() }}
    widget_url: ~              # e.g. https://cdn.x-commerce.io/widget.js; ~ serves the bundled copy
    shop_key: ~                # shop key from X-Commerce (public, bound to the allowed domains)
    api_url: https://x-commerce.io/api/chat/v1
    server_api_url: ~          # only when the server reaches the API another way, e.g. http://host.docker.internal:3000/api/chat/v1
    assistant_name: Mia
    encryption_key: ~          # for the shop key saved in the admin, see above
    search:
        enabled: true          # W3 in the site search field
        selector: ~            # CSS selector of the search input; ~ finds it automatically
    consent:
        required: false        # load the assistant only after cookie consent (admin setting wins)
        cookie: x-commerce-chat
        cmp_vendor: ~          # consentmanager.net vendor id; the CMP releases the script after consent
    products:                  # findProducts: product pages
        templates: [product]   # page template keys; [] = no products
        currency: EUR
        properties: { price: price, sku: sku, stock: stock, description: [teaser, description], image: image }
    shop_info:
        pages: []              # paths for answerQuestions, e.g. ['/shipping', '/faq']; [] = found automatically
        auto_pages: true
    api:
        token: '%env(default::XC_API_TOKEN)%'   # tool API; empty = off
    tools:
        disabled: []           # e.g. [contact_form_submit] (also removes the widget's contact form)
    exclude_paths: []          # path prefixes the assistant never searches or reads, e.g. ['/preview']
    facts:                     # public facts for the assistant (the only source for contact details)
        contact_email: info@example.com
        phone: '+49 30 1234567'
        opening_hours: 'Mo–Fr 9–17 Uhr'
        address: 'Musterstraße 1, 10115 Berlin'
    leads:
        recipient: ~           # e-mail address for contact requests
        sender: ~              # From address; ~ = mailer default
    webspaces:                 # overrides per webspace key: enabled, auto_inject, assistant_name, shop_key,
        profihost:             # search, exclude_paths, facts, leads.recipient, consent
            exclude_paths: ['/preview']
            search:
                enabled: false
            consent:
                required: true
                cookie: cmp_chat
        internal:
            enabled: false
```

## Chat API (X-Commerce)

The widget talks straight to the X-Commerce chat API with the shop key; the Sulu site only places the script
tag and answers the tool endpoints. Contract: `backend/openapi/chat.json` in bitbucket.org/solution-25/x-commerce.

| Call | Purpose |
| --- | --- |
| `GET  {api}/shops/{shopKey}/heartbeat` | Connection check from the bundle: 204, or 403 for a wrong key or Origin |
| `GET  {api}/shops/{shopKey}/config` | Published widget config: name, greeting, colour, position, launcher text, AI notice, capabilities (ETag, max-age 60) |
| `POST {api}/shops/{shopKey}/conversations` | `{locale, pageUrl, visitorId}` → 201 `{conversationId, sessionToken, expiresAt, visitorId}` |
| `POST {api}/conversations/{id}/messages` | `Authorization: Bearer <sessionToken>`, `{clientMessageId, text, productPage?}`; answer as server-sent events |
| `GET  {api}/conversations/{id}/messages` | `{items: [{id, sender, text, products?, createdAt}]}`, to reopen the chat after a page load |

Stream events: `start`, `token` `{text}`, `tool_result` `{tool, status, data}`, `ping`, `end` `{messageId, finishReason}`,
`error` `{code: busy|assistant_busy|budget_exhausted|internal, message, traceId}`; unknown events are ignored. Errors
before the stream: `{statusCode, message, error}` (400, 401, 403, 404, 409 while an answer is still being written, 429).

What the widget does with it: keeps `visitorId` in localStorage and the conversation in sessionStorage until
`expiresAt`; sends each message with a new `clientMessageId` and resends it once with the same ID when the stream
drops before `end`; waits and retries on 409; starts a new conversation on 401; shows product cards and page cards
from `tool_result`.

Connection check from the console: `bin/console x-commerce:heartbeat [-w webspace] [-u https://site]` calls the
heartbeat with the site's address as Origin, so X-Commerce checks the key and the allowed domain.

X-Commerce emails the merchant after an hour without a heartbeat. The bundle sends one on its own: after a website
response has been sent, at most every 30 minutes per webspace and shop key (`AutoHeartbeatListener`; any request
counts, also bots and uptime monitors). A new shop key sends at once. Only a site without any request for an hour
would show as disconnected, so a cron job every 30 minutes is still recommended, for example
`*/30 * * * * cd /var/www/site && bin/console x-commerce:heartbeat --no-interaction`.

When X-Commerce answers the widget's configuration with 404 (no active release, or the assistant is switched
off, for example because the subscription is inactive), the assistant and the search hint are hidden. A chat
that gets 404 shows "The assistant is not available right now."

## Development

### Tests

Unit tests (PHPUnit) cover the settings and their defaults, product mapping and price parsing, the product catalogue,
shop info, the tool endpoints (404, no-store, contact validation and lead flow), the connection checks with mocked
dependencies, and the widget tag (attributes, consent, tools, context). They need no database. Run them in a copy of
the bundle, so no `vendor/` folder ends up in the bundle (projects use it as a Composer path repository):

```bash
rm -rf /tmp/xc-test && rsync -a --exclude .git --exclude vendor --exclude composer.lock x-commerce-sulu-bundle/ /tmp/xc-test/ \
  && cd /tmp/xc-test
composer install --ignore-platform-req='ext-*' --no-scripts
vendor/bin/phpunit
composer lint
composer cs        # PSR-12; composer cs-fix fixes what it can
```

Without a local PHP, copy the bundle first (the `rsync` line above), then install the dependencies with the Composer
image for the PHP version the checks run on (8.4 here; there is no lock file, so Composer picks versions for that PHP):

```bash
docker run --rm -v /tmp/xc-test:/app -w /app composer:2 \
  sh -c "composer config platform.php 8.4.1 && composer install --ignore-platform-req='ext-*' --no-scripts"
docker run --rm -v /tmp/xc-test:/app -w /app php:8.4-cli \
  sh -c 'vendor/bin/phpunit && vendor/bin/phpcs'
```

### CI

`bitbucket-pipelines.yml` runs on every branch and pull request, in parallel (same layout as the solution25
Shopware plugins):

- **PHP 8.3 · PHPCS & unit tests**: `composer validate`, PHP syntax of `src`, `tests`, `config` and `migrations`,
  PHPCS (PSR-12, `phpcs.xml.dist`) and the unit tests.
- **PHP 8.2 · unit tests**: PHP syntax and the unit tests on the lowest supported PHP version.
- **JavaScript syntax**: `node --check` of the widget and a parse of the admin screen (JSX with Flow types,
  `@babel/parser`).

### Admin screen

`assets/admin/` is built by the project (see Installation). After changing it, rebuild the project's admin.

### Structure

```
config/routes.php                       website routes: tool endpoints and Tool API
config/routes_admin.php                 admin API (overview, connection test, save)
config/services.php                     services
migrations/                             xc_webspace_settings (+ consent columns)
src/XCommerceSuluBundle.php             configuration tree
src/Widget/WidgetRenderer.php           the script tag: attributes, consent, tools, shop context
src/Widget/ShopKeys.php                 shop key per webspace, API addresses
src/EventListener/InjectWidgetListener  adds the tag before </body>
src/Twig/XCommerceExtension.php         {{ x_commerce_widget() }}
src/Controller/ToolsController.php      tool endpoints /x-commerce/tools/* (products, shop-info, contact)
src/Shop/                               product pages (catalogue, mapping, repository) and shop info
src/Content/ContentIndex.php            reads Sulu's website search index
src/Connection/                         heartbeat to X-Commerce and the site checks of the connection test
src/Controller/Admin/                   admin API: overview, connection test, save
src/Settings/                           settings saved in the admin, encryption
src/Tool/, src/Api/, src/Command/       MCP-shaped tools, Tool API, console commands
src/Lead/                               lead flow (event, e-mail, limits)
public/widget.js                        website widget (shared with the Shopware plugin)
assets/admin/                           Settings › X-Commerce (React)
tests/Unit/                             PHPUnit tests
```

## Depends on X-Commerce

These parts are ready in the bundle and take effect once X-Commerce provides them:

- a signed call from X-Commerce to the site (the skipped connection test step) and pairing that hands over the
  Tool API token,
- how X-Commerce gets the website content beyond the tool calls (planned as webhooks),
- the production API address to use as the default (`api_url`).

## Not done yet

- Admin screen: saving page templates, the form mapping and the contact form switches; sending leads through a Sulu
  form (today: e-mail and `LeadSubmittedEvent` listeners)
- Products from articles (only pages are read) and prices in more than one currency
- Where ProfiHost's leads go (XC-240): e-mail works; Zendesk or a Sulu form needs a listener
