# 1.0.0

- First release of the X-Commerce AI Shopping Assistant for Sulu 3.
- AI assistant on the website: chat window and an "Ask" row in the site search.
- The assistant finds product pages, answers questions from the site's facts and information pages, and sends contact requests through the bundle's lead flow (with the visitor's consent and rate limits).
- Connection per webspace in the admin: shop key and signing secret from X-Commerce, connection test, disconnect.
- Pairing with X-Commerce: signed tool calls, verified per request.
- The site only allows the assistant actions that are switched on for it in X-Commerce.
- Sulu permission "Settings › X-Commerce" for the admin screen and its actions. After installing, tick it for the roles that manage X-Commerce (Settings › User roles); Sulu does not grant new permissions automatically.
- No personal visitor data in pages or sent to X-Commerce; only the page path is sent, never query or fragment.
- A wrong encryption key switches the assistant off instead of breaking the site.
