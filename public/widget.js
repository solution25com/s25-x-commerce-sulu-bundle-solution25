(() => {
  'use strict';

  if (window.Solu1XCommerce && window.Solu1XCommerce.__ready) {
    return;
  }

  const script = document.currentScript || document.querySelector('script[data-solu1-x-commerce]');
  const ds = (script && script.dataset) || {};
  const assetBase = ds.assets || (script && script.src ? new URL('.', script.src).href : '/');

  const cfg = {
    api: (ds.api || '').replace(/\/+$/, ''),
    shopKey: ds.shopKey || '',
    locale: ds.locale || document.documentElement.lang || 'de',
    siteLocale: ds.locale || '',
    webspace: ds.webspace || '',
    siteName: ds.siteName || document.title,
    name: ds.name || 'Mia',
    search: ds.search || 'auto',
    searchPopup: !['off', 'merge'].includes(ds.searchPopup),
    searchMerge: ds.searchPopup === 'merge',
    consentCookie: ds.consentCookie || '',
    consentWebsite: ds.consentWebsite || '',
    tools: (ds.tools || '').replace(/\/+$/, ''),
    publicPage: ds.publicPage === '1',
    toolFeatures: (ds.toolFeatures === undefined ? 'cart,orders,contact' : ds.toolFeatures).split(',').map((f) => f.trim()).filter(Boolean),
    page: (() => {
      try {
        const value = JSON.parse(ds.page || 'null');
        return value && typeof value === 'object' && !Array.isArray(value) ? value : null;
      } catch (e) {
        return null;
      }
    })(),
  };
  // Only public pages (home, categories, products, search) send their path, never the query or fragment.
  // Account, checkout and order pages can carry private codes, so they send the shop's address only.
  const pageAddress = () => location.origin + (cfg.publicPage ? location.pathname : '/');
  const pageProduct = () => (cfg.page && cfg.page.type === 'product' && cfg.page.product && cfg.page.product.name ? cfg.page.product : null);
  // X-Commerce reads productPage: the product's name and ID, only when the name is plain text.
  const productPage = () => {
    const product = pageProduct();
    const name = product && typeof product.name === 'string' ? product.name.trim() : '';
    if (!name || name.length > 200 || /https?:\/\/|\S+@\S+|[\r\n\u2028\u2029]/i.test(name)) return null;
    const id = typeof product.id === 'string' && /^[a-zA-Z0-9_-]{1,128}$/.test(product.id) ? product.id : '';
    return id ? { name, id } : { name };
  };
  let lang = cfg.locale.slice(0, 2).toLowerCase();

  const TEXT = {
    de: {
      launcher: 'Frag {name}',
      status: 'Online · antwortet sofort',
      connecting: 'Verbinde …',
      offline: 'Gerade nicht erreichbar',
      notice: 'KI-Assistent · Antworten können Fehler enthalten',
      greeting: 'Hi! Ich bin {name}. Suchst du etwas Bestimmtes?',
      startFind: 'Produkt finden',
      startFindText: 'Ich suche ',
      startOrder: 'Wo ist meine Bestellung?',
      startShipping: 'Versand und Rückgabe',
      startShippingText: 'Wie sind eure Versand- und Rückgabebedingungen?',
      startAbout: 'Was bietet ihr an?',
      startContact: 'Kontakt aufnehmen',
      startContactText: 'Ich möchte euch kontaktieren.',
      startHuman: 'Nachricht an das Team',
      startHumanText: 'Ich möchte dem Team eine Nachricht schreiben.',
      startProduct: 'Über diesen Artikel',
      startProductText: 'Erzähl mir mehr über {product}.',
      startOptions: 'Verfügbare Varianten',
      startOptionsText: 'Welche Varianten gibt es für {product}?',
      startSimilar: 'Ähnliche Artikel',
      startSimilarText: 'Zeig mir ähnliche Artikel wie {product}.',
      placeholder: 'Nachricht schreiben…',
      fullPlaceholder: 'Nachfrage stellen oder neue Suche…',
      fullSubtitle: 'Suchassistent von {site}',
      fullNotice: 'KI-Assistent · Antworten aus den Inhalten dieser Website · Antworten können Fehler enthalten',
      close: 'Schließen',
      small: 'Kleines Fenster',
      newSearch: 'Neue Suche',
      send: 'Senden',
      chip: 'Mit {name} suchen',
      ask: '{name} fragen: „{q}“',
      askSub: 'Passende Seiten und Antworten von dieser Website',
      askSubShop: 'Passende Artikel, Lieferzeit und Beratung',
      results: 'Artikel',
      enter: 'Enter ↵',
      typing: '{name} schreibt …',
      error: 'Das hat gerade nicht geklappt. Bitte versuch es noch einmal.',
      notConnected: 'Der Assistent ist auf dieser Website noch nicht verbunden.',
      unavailable: 'Der Assistent ist gerade nicht verfügbar.',
      busy: 'Gerade kommen sehr viele Fragen an. Bitte versuch es gleich noch einmal.',
      open: 'Öffnen',
      view: 'Ansehen',
      addToCart: 'In den Warenkorb',
      added: 'Hinzugefügt',
      addFailed: 'Das konnte nicht in den Warenkorb gelegt werden.',
      cartTitle: 'Warenkorb · {n} Artikel',
      cartTitleOne: 'Warenkorb · 1 Artikel',
      cartEmpty: 'Dein Warenkorb ist leer.',
      total: 'Summe',
      viewCart: 'Warenkorb',
      checkout: 'Zur Kasse',
      ordersTitle: 'Deine letzten Bestellungen',
      order: 'Bestellung {n}',
      noOrders: 'Du hast noch keine Bestellungen.',
      allOrders: 'Alle Bestellungen',
      signInOrders: 'Melde dich an, damit ich deine Bestellungen sehen kann.',
      signIn: 'Anmelden',
      tracking: 'Sendungsnummer',
      contactTitle: 'Nachricht an das Team',
      fName: 'Name',
      fEmail: 'E-Mail',
      fPhone: 'Telefon',
      fMessage: 'Deine Nachricht',
      sendForm: 'Absenden',
      contactSent: 'Danke! Das Team meldet sich bei dir.',
      contactPrivacy: 'Ich bin einverstanden, dass meine Angaben an den Shop gehen, damit er meine Anfrage beantworten kann.',
      formTooMany: 'Zu viele Nachrichten in kurzer Zeit. Bitte versuch es gleich noch einmal.',
      formCaptcha: 'Bitte nutze für diese Nachricht das Kontaktformular des Shops.',
      formInvalid: 'Bitte prüf die markierten Felder.',
      handover: 'Schreib dem Team hier eine Nachricht, es meldet sich bei dir.',
      handoverNoForm: 'Das Team erreichst du über das Kontaktformular des Shops.',
      stalled: 'Die Antwort dauert zu lange. Bitte versuch es noch einmal.',
      offer: '{qty} × {product}',
      fromPrice: 'ab {price}',
      invalidField: 'Bitte prüf dieses Feld.',
      privacyRequired: 'Bitte stimm zu, damit wir deine Nachricht senden können.',
      toolFailed: 'Das hat im Shop gerade nicht geklappt.',
    },
    en: {
      launcher: 'Ask {name}',
      status: 'Online · replies instantly',
      connecting: 'Connecting …',
      offline: 'Not available right now',
      notice: 'AI assistant · Answers can contain mistakes',
      greeting: 'Hi! I am {name}. Looking for something specific?',
      startFind: 'Find a product',
      startFindText: "I'm looking for ",
      startOrder: 'Where is my order?',
      startShipping: 'Shipping and returns',
      startShippingText: 'What are your shipping and return terms?',
      startAbout: 'What do you offer?',
      startContact: 'Get in touch',
      startContactText: 'I would like to get in touch with you.',
      startHuman: 'Message the team',
      startHumanText: 'I would like to send the team a message.',
      startProduct: 'About this product',
      startProductText: 'Tell me more about {product}.',
      startOptions: 'Available options',
      startOptionsText: 'Which options are available for {product}?',
      startSimilar: 'Similar products',
      startSimilarText: 'Show me products similar to {product}.',
      placeholder: 'Write a message…',
      fullPlaceholder: 'Ask a follow-up or start a new search…',
      fullSubtitle: 'Search assistant of {site}',
      fullNotice: 'AI assistant · Answers from this website’s content · Answers can contain mistakes',
      close: 'Close',
      small: 'Small window',
      newSearch: 'New search',
      send: 'Send',
      chip: 'Search with {name}',
      ask: 'Ask {name}: “{q}”',
      askSub: 'Matching pages and answers from this website',
      askSubShop: 'Matching products, delivery times and advice',
      results: 'Products',
      enter: 'Enter ↵',
      typing: '{name} is typing …',
      error: 'That did not work. Please try again.',
      notConnected: 'The assistant is not connected on this website yet.',
      unavailable: 'The assistant is not available right now.',
      busy: 'Lots of questions right now. Please try again in a moment.',
      open: 'Open',
      view: 'View',
      addToCart: 'Add to cart',
      added: 'Added',
      addFailed: 'This could not be added to the cart.',
      cartTitle: 'Cart · {n} items',
      cartTitleOne: 'Cart · 1 item',
      cartEmpty: 'Your cart is empty.',
      total: 'Total',
      viewCart: 'View cart',
      checkout: 'Checkout',
      ordersTitle: 'Your latest orders',
      order: 'Order {n}',
      noOrders: 'You have no orders yet.',
      allOrders: 'All orders',
      signInOrders: 'Sign in so I can see your orders.',
      signIn: 'Sign in',
      tracking: 'Tracking number',
      contactTitle: 'Message to the team',
      fName: 'Name',
      fEmail: 'Email',
      fPhone: 'Phone',
      fMessage: 'Your message',
      sendForm: 'Send',
      contactSent: 'Thanks! The team will get back to you.',
      contactPrivacy: 'I agree that my details go to the shop so it can answer my request.',
      formTooMany: 'Too many messages in a short time. Please try again in a moment.',
      formCaptcha: 'Please use the shop\'s contact form for this message.',
      formInvalid: 'Please check the marked fields.',
      handover: 'Leave the team a message here and they will get back to you.',
      handoverNoForm: 'You can reach the team through the shop’s contact form.',
      stalled: 'The answer is taking too long. Please try again.',
      offer: '{qty} × {product}',
      fromPrice: 'from {price}',
      invalidField: 'Please check this field.',
      privacyRequired: 'Please agree so we can send your message.',
      toolFailed: 'That did not work in the shop just now.',
    },
  };

  const t = (key, vars = {}) =>
    (TEXT[lang] || TEXT.en)[key].replace(/\{(\w+)\}/g, (_, k) =>
      k === 'name' ? cfg.name : k === 'site' ? cfg.siteName : vars[k] ?? '',
    );

  const esc = (s) =>
    String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

  const safeUrl = (url) => {
    if (!url) return null;
    try {
      const u = new URL(url, location.href);
      return u.protocol === 'http:' || u.protocol === 'https:' ? u.href : null;
    } catch (e) {
      return null;
    }
  };

  const ICONS = {
    x: '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
    up: '<path d="m5 12 7-7 7 7"/><path d="M12 19V5"/>',
    minimize: '<path d="m14 10 7-7"/><path d="M20 10h-6V4"/><path d="m3 21 7-7"/><path d="M4 14h6v6"/>',
    reset: '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/>',
  };
  const icon = (name, size, width = 1.5) =>
    `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="${width}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONS[name]}</svg>`;

  // A still image: a looping video would need a pause button.
  const avatar = (size) => `<span class="av av${size}" aria-hidden="true"><img src="${assetBase}mia.jpg" alt=""></span>`;

  const loadFont = () => {
    if (document.getElementById('xc-font')) return;
    const style = document.createElement('style');
    style.id = 'xc-font';
    style.textContent = [400, 500, 600]
      .map((w) => `@font-face{font-family:'XC Geist';src:url(${assetBase}fonts/geist-${w}.woff2) format('woff2');font-weight:${w};font-style:normal;font-display:swap}`)
      .join('');
    document.head.appendChild(style);
  };

  const CSS = `
:host{all:initial;
  --xc-ink:#1c1917;--xc-ink-2:#57534e;--xc-muted:#78716c;--xc-faint:#a8a29e;--xc-line:#e7e5e4;--xc-soft:#f5f5f4;
  --xc-bg:#ffffff;--xc-accent:#1c1917;--xc-on-accent:#ffffff;--xc-online:#12b76a;--xc-ok:#067647;--xc-img:#efeeeb;
  --xc-avatar:#e8e6e1;--xc-z:2147483000}
*{box-sizing:border-box}
[hidden]{display:none!important}
.root{font-family:var(--xc-font,'XC Geist',system-ui,-apple-system,'Segoe UI',Roboto,sans-serif);color:var(--xc-ink);-webkit-font-smoothing:antialiased;font-size:14px;line-height:20px}
button{font:inherit;color:inherit;background:none;border:0;margin:0;padding:0;cursor:pointer}
button:focus-visible,a:focus-visible,.opt:focus-visible{outline:2px solid var(--xc-accent);outline-offset:2px}
.sr{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
.av{flex:none;display:block;border-radius:999px;overflow:hidden;background:var(--xc-avatar)}
.av video,.av img{width:100%;height:100%;object-fit:cover;display:block}
.av36{width:36px;height:36px}.av32{width:32px;height:32px}.av18{width:18px;height:18px}

.launcher{position:fixed;right:32px;bottom:32px;z-index:var(--xc-z);height:52px;display:flex;align-items:center;gap:10px;
  padding:0 20px 0 8px;border:1px solid var(--xc-line);border-radius:999px;background:var(--xc-bg);
  box-shadow:0 12px 32px -8px rgba(28,25,23,.25);font-size:15px;color:var(--xc-ink)}
.launcher:hover{box-shadow:0 14px 36px -8px rgba(28,25,23,.32)}

.backdrop{position:fixed;inset:0;z-index:calc(var(--xc-z) + 1);background:rgba(255,255,255,.45);
  backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px)}
.win{position:fixed;z-index:calc(var(--xc-z) + 2);display:flex;flex-direction:column;background:var(--xc-bg);
  border:1px solid var(--xc-line);border-radius:16px;overflow:hidden}
.win[data-mode=panel]{right:32px;bottom:32px;width:380px;height:560px;max-height:calc(100vh - 64px);
  box-shadow:0 24px 48px -12px rgba(28,25,23,.25)}
.win[data-mode=full]{top:56px;left:50%;transform:translateX(-50%);width:880px;max-width:calc(100vw - 32px);
  max-height:calc(100vh - 88px);box-shadow:0 32px 64px -16px rgba(28,25,23,.3)}
.win[data-mode=panel] .full-only,.win[data-mode=full] .panel-only{display:none!important}

.hd{flex:none;display:flex;align-items:center;gap:10px;padding:12px 14px;border-bottom:1px solid var(--xc-line)}
.who{flex:1 1 auto;min-width:0;display:flex;flex-direction:column}
.nm{font-size:15px;line-height:20px;color:var(--xc-ink)}
.st{display:flex;align-items:center;gap:6px;font-size:12px;line-height:16px;color:var(--xc-muted)}
.dot{width:6px;height:6px;flex:none;border-radius:999px;background:var(--xc-online)}
.st[data-state=connecting] .dot,.st:not([data-state]) .dot{background:var(--xc-faint)}
.st[data-state=offline] .dot{background:#b42318}
.tbtn{height:32px;padding:0 10px;display:inline-flex;align-items:center;gap:6px;border-radius:999px;font-size:13px;color:var(--xc-ink-2);white-space:nowrap}
.tbtn:hover,.x:hover,.chip:hover{background:var(--xc-soft)}
.x{width:32px;height:32px;flex:none;border-radius:6px;display:flex;align-items:center;justify-content:center;color:var(--xc-ink-2)}

.bd{flex:1 1 auto;min-height:0;overflow-y:auto;display:flex;flex-direction:column;overscroll-behavior:contain}
.win[data-mode=panel] .bd{padding:14px;gap:10px}
.win[data-mode=full] .bd{padding:20px 28px 16px;gap:14px}
.notice{margin:0 0 2px;font-size:11px;line-height:15px;color:var(--xc-muted);text-align:center}
.msg{margin:0;max-width:85%;font-size:14px;line-height:20px;white-space:pre-wrap;overflow-wrap:anywhere}
.msg.u{align-self:flex-end;max-width:78%;background:var(--xc-accent);color:var(--xc-on-accent);border-radius:16px 16px 4px 16px;padding:10px 14px}
.msg.b{align-self:flex-start;background:var(--xc-soft);color:var(--xc-ink);border-radius:16px 16px 16px 4px;padding:10px 14px}
.win[data-mode=full] .msg.b{background:none;padding:0;border-radius:0;max-width:none;line-height:21px}
.note{margin:0;font-size:13px;line-height:19px;color:var(--xc-ink-2)}
.card .cl{display:contents;color:inherit;text-decoration:none}
.card .acts{flex:none;display:flex;flex-direction:column;gap:6px}
.win[data-mode=full] .card .acts{flex-direction:row}
.win[data-mode=full] .card .acts .act{flex:1 1 0}
.card .act.alt{background:var(--xc-bg);color:var(--xc-accent);box-shadow:inset 0 0 0 1px var(--xc-accent)}
.card a.act{text-decoration:none}
.card .act[disabled]{opacity:.6;cursor:default}
.box{align-self:stretch;border:1px solid var(--xc-line);border-radius:10px;padding:10px 12px;background:var(--xc-bg);display:flex;flex-direction:column;gap:6px;font-size:13px;line-height:18px;color:var(--xc-ink)}
.box .h{font-weight:600}
.box .row{display:flex;justify-content:space-between;gap:12px}
.box .row span:first-child{min-width:0;overflow-wrap:anywhere}
.box .row span:last-child{flex:none}
.box .mu{color:var(--xc-muted)}
.box .tot{font-weight:600;border-top:1px solid var(--xc-line);padding-top:6px}
.box .btns{display:flex;flex-wrap:wrap;gap:8px;margin-top:4px}
.box .btn{height:32px;padding:0 14px;display:inline-flex;align-items:center;justify-content:center;border-radius:999px;font-size:13px;text-decoration:none;white-space:nowrap}
.box .btn.p{background:var(--xc-accent);color:var(--xc-on-accent)}
.box .btn.s{box-shadow:inset 0 0 0 1px var(--xc-line);color:var(--xc-ink)}
.box .ord{display:flex;flex-direction:column;gap:2px;padding:6px 0;border-top:1px solid var(--xc-line)}
.box .ord:first-of-type{border-top:0;padding-top:0}
.box label{display:flex;flex-direction:column;gap:4px;font-size:12px;color:var(--xc-muted)}
.box input,.box textarea{font:inherit;font-size:13px;color:var(--xc-ink);background:var(--xc-bg);border:1px solid var(--xc-line);border-radius:8px;padding:8px 10px;width:100%;box-sizing:border-box}
.box textarea{min-height:72px;resize:vertical}
.box .bad{border-color:#b42318}
.box .err,.box .ferr{color:#b42318}
.box .ferr{font-size:12px}
.box label.ok{flex-direction:row;align-items:flex-start;gap:8px}
.box label.ok input{width:auto;margin:2px 0 0}
.box label.ok.bad{color:#b42318}
.dots{display:inline-flex;gap:4px;align-items:center;height:20px}
.dots i{width:6px;height:6px;border-radius:999px;background:var(--xc-muted);animation:xc-b 1s infinite ease-in-out}
.dots i:nth-child(2){animation-delay:.15s}.dots i:nth-child(3){animation-delay:.3s}
:host([data-position=left]) .launcher,:host([data-position=left]) .win[data-mode=panel]{right:auto;left:32px}
.msg.b{white-space:pre-line}
@keyframes xc-b{0%,80%,100%{opacity:.3}40%{opacity:1}}

.cards{display:flex;flex-direction:column;gap:8px}
.card{display:flex;align-items:center;gap:10px;border:1px solid var(--xc-line);border-radius:10px;padding:8px;color:inherit;text-decoration:none;background:var(--xc-bg)}
a.card:hover{border-color:var(--xc-faint)}
.card .img{width:52px;height:64px;flex:none;border-radius:6px;background:var(--xc-img);object-fit:cover;display:block}
.card .tx{flex:1 1 auto;min-width:0;display:flex;flex-direction:column}
.card .t{font-size:14px;line-height:20px;color:var(--xc-ink)}
.card .s{font-size:12px;line-height:16px;color:var(--xc-muted);display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.card .m{font-size:12px;line-height:16px;color:var(--xc-ok)}
.card .act{flex:none;height:32px;padding:0 12px;display:inline-flex;align-items:center;justify-content:center;border-radius:999px;background:var(--xc-accent);color:var(--xc-on-accent);font-size:13px;white-space:nowrap}
.win[data-mode=full] .cards{flex-direction:row;gap:12px}
.win[data-mode=full] .card{flex:0 1 calc((100% - 24px) / 3);min-width:0;flex-direction:column;align-items:stretch;gap:8px;border-radius:12px}
.win[data-mode=full] .card .img{width:100%;height:150px;border-radius:8px}
.win[data-mode=full] .card .tx{padding:0 4px;flex:1 1 auto}
.win[data-mode=full] .card .s{font-size:13px;line-height:18px;color:var(--xc-ink-2);-webkit-line-clamp:3}
.win[data-mode=full] .card .act{height:34px}

.chips{display:flex;flex-wrap:wrap;gap:6px}
.chip{height:30px;padding:0 12px;display:inline-flex;align-items:center;border:1px solid var(--xc-line);border-radius:999px;font-size:13px;color:var(--xc-ink);white-space:nowrap}

.ft{flex:none;padding:12px 14px;border-top:1px solid var(--xc-line);margin:0}
.inp{height:42px;border:1px solid var(--xc-line);border-radius:999px;padding:0 5px 0 16px;display:flex;align-items:center;gap:8px;background:var(--xc-bg)}
.inp:focus-within{border-color:var(--xc-ink)}
.inp input{flex:1 1 auto;min-width:0;height:100%;border:0;outline:0;background:transparent;font:inherit;font-size:14px;color:var(--xc-ink);padding:0}
.inp input::placeholder{color:var(--xc-muted);opacity:1}
.send{width:32px;height:32px;flex:none;border-radius:999px;background:var(--xc-accent);color:var(--xc-on-accent);display:flex;align-items:center;justify-content:center}
.send:disabled{opacity:.35;cursor:default}
.fnote{flex:none;margin:0;padding:0 14px 10px;text-align:center;font-size:11px;line-height:15px;color:var(--xc-muted)}

.schip{position:fixed;z-index:var(--xc-z);display:inline-flex;align-items:center;gap:6px;height:26px;padding:0 10px 0 4px;border-radius:999px;background:var(--xc-soft);font-size:12px;line-height:16px;color:var(--xc-ink-2);white-space:nowrap}
.sp{position:fixed;z-index:calc(var(--xc-z) + 3);background:var(--xc-bg);border:1px solid var(--xc-line);border-radius:16px;padding:8px;display:flex;flex-direction:column;gap:4px;box-shadow:0 24px 48px -12px rgba(28,25,23,.2)}
.opt{display:flex;align-items:center;gap:12px;padding:10px 12px;border-radius:10px;width:100%;text-align:left;cursor:pointer}
.opt[aria-selected=true],.opt:hover{background:var(--xc-soft)}
.opt .tx{flex:1 1 auto;min-width:0;display:flex;flex-direction:column}
.opt .a{font-size:14px;line-height:20px;color:var(--xc-ink);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.opt .b{font-size:12px;line-height:16px;color:var(--xc-muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.opt .k{font-size:12px;color:var(--xc-muted);white-space:nowrap}

@media (max-width:640px){
  .launcher{right:16px;bottom:16px}
  :host([data-position=left]) .launcher{left:16px}
  .win[data-mode=panel],.win[data-mode=full]{inset:0;width:auto;height:auto;max-width:none;max-height:none;transform:none;border:0;border-radius:0}
  .win[data-mode=full] .bd{padding:16px}
  .win[data-mode=full] .cards{flex-direction:column}
  .win[data-mode=full] .card{flex:1 1 auto;flex-direction:row;align-items:center;border-radius:10px}
  .win[data-mode=full] .card .img{width:52px;height:64px;border-radius:6px}
  .tbtn .lbl,.tbtn[data-act=small]{display:none}
}
@media (prefers-reduced-motion:reduce){.dots i{animation:none;opacity:.6}}
`;

  const storage = (area) => ({
    get(key) {
      try {
        return window[area].getItem(key);
      } catch (e) {
        return null;
      }
    },
    set(key, value) {
      try {
        window[area].setItem(key, value);
      } catch (e) {
      }
    },
    remove(key) {
      try {
        window[area].removeItem(key);
      } catch (e) {
      }
    },
  });

  const session = {
    key: () => 'solu1-x-commerce:conversation:' + cfg.shopKey,
    load() {
      try {
        const value = JSON.parse(storage('sessionStorage').get(this.key()) || 'null');
        const valid = value && value.id && value.token && (!value.expiresAt || Date.parse(value.expiresAt) > Date.now());
        return valid ? value : null;
      } catch (e) {
        return null;
      }
    },
    save(value) {
      storage('sessionStorage').set(this.key(), JSON.stringify(value));
    },
    remove() {
      storage('sessionStorage').remove(this.key());
      cardStore.clear();
    },
  };

  const cardStore = {
    key: () => 'solu1-x-commerce:cards:' + cfg.shopKey,
    all() {
      try {
        const value = JSON.parse(storage('sessionStorage').get(this.key()) || '{}');
        return value && typeof value === 'object' && !Array.isArray(value) ? value : {};
      } catch (e) {
        return {};
      }
    },
    get(messageId) {
      const cards = messageId ? this.all()[messageId] : null;
      return Array.isArray(cards) ? cards : null;
    },
    save(messageId, cards) {
      if (!messageId || !cards.length) return;
      const entries = Object.entries(this.all()).slice(-29);
      entries.push([messageId, cards.slice(0, 3)]);
      storage('sessionStorage').set(this.key(), JSON.stringify(Object.fromEntries(entries)));
    },
    clear() {
      storage('sessionStorage').remove(this.key());
    },
  };

  const visitor = {
    key: () => 'solu1-x-commerce:visitor:' + cfg.shopKey,
    load: () => storage('localStorage').get(visitor.key()),
    save: (id) => id && storage('localStorage').set(visitor.key(), id),
  };

  const uuid = () => {
    if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 15) | 64;
    b[8] = (b[8] & 63) | 128;
    const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
    return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
  };

  const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

  const money = (cents, currency) => {
    try {
      return new Intl.NumberFormat(cfg.locale.replace('_', '-'), { style: 'currency', currency }).format(cents / 100);
    } catch (e) {
      return `${(cents / 100).toFixed(2)} ${currency}`;
    }
  };

  const CAPABILITY = {
    products: 'findProducts',
    cart: 'addToCart',
    checkout: 'checkout',
    orders: 'lookUpOrders',
    contact: 'contactForm',
    handover: 'handOver',
  };
  let capabilities = null;
  const allowed = (feature) => !capabilities || capabilities[CAPABILITY[feature]] !== false;
  const canUse = (feature) =>
    Boolean(cfg.tools) && (feature === 'products' || cfg.toolFeatures.includes(feature === 'checkout' ? 'cart' : feature)) && allowed(feature);

  const STALL_MS = 45000;
  const SHOP_TIMEOUT_MS = 20000;

  function cardFor(p) {
    const price = typeof p.priceCents === 'number' && p.currency ? money(p.priceCents, p.currency) : '';
    const from = typeof p.fromPriceCents === 'number' && p.currency ? money(p.fromPriceCents, p.currency) : '';
    return {
      id: p.id ? String(p.id) : '',
      title: p.name,
      meta: from ? `${price} · ${t('fromPrice', { price: from })}` : price,
      url: p.url,
      image: p.imageUrl,
      action: t('view'),
      productId: canUse('cart') && p.id && p.available !== false && !p.requiresOptions ? String(p.id) : '',
    };
  }

  function cardsFrom(result) {
    const data = (result && result.data) || {};
    const products = Array.isArray(data.products) ? data.products : [];
    return products.map(cardFor).filter((c) => c.title);
  }

  async function readEvents(body, onEvent) {
    const reader = body.getReader();
    const decoder = new TextDecoder();
    let buffer = '';
    for (;;) {
      const { value, done } = await reader.read();
      buffer += decoder.decode(value || new Uint8Array(), { stream: !done });
      let end;
      while ((end = buffer.indexOf('\n\n')) !== -1) {
        const frame = buffer.slice(0, end);
        buffer = buffer.slice(end + 2);
        let event = 'message';
        const data = [];
        frame.split('\n').forEach((line) => {
          if (line.startsWith('event:')) event = line.slice(6).trim();
          else if (line.startsWith('data:')) data.push(line.slice(5).replace(/^ /, ''));
        });
        if (data.length) {
          let parsed = {};
          try {
            parsed = JSON.parse(data.join('\n'));
          } catch (e) {
            continue;
          }
          onEvent(event, parsed);
        }
      }
      if (done) return;
    }
  }

  class XCommerceChat extends HTMLElement {
    constructor() {
      super();
      this.mode = 'closed';
      this.history = [];
      this.conversation = null;
      this.busy = false;
      this.lastFocus = null;
      this.search = null;

      const root = this.attachShadow({ mode: 'open' });
      root.innerHTML = `<style>${CSS}</style>
<div class="root">
  <button class="launcher" type="button" aria-haspopup="dialog">${avatar(36)}<span class="lt" data-t="launcher">${esc(t('launcher'))}</span></button>
  <div class="backdrop" hidden></div>
  <section class="win" role="dialog" aria-label="${esc(cfg.name)}" data-mode="panel" hidden>
    <div class="hd">
      ${avatar(32)}
      <div class="who">
        <span class="nm">${esc(cfg.name)}</span>
        <span class="st"><span class="dot"></span><span class="panel-only" data-t="connecting">${esc(t('connecting'))}</span><span class="full-only" data-t="fullSubtitle">${esc(t('fullSubtitle'))}</span></span>
      </div>
      <button class="tbtn full-only" type="button" data-act="small">${icon('minimize', 14)}<span class="lbl" data-t="small">${esc(t('small'))}</span></button>
      <button class="tbtn full-only" type="button" data-act="reset">${icon('reset', 14)}<span class="lbl" data-t="newSearch">${esc(t('newSearch'))}</span></button>
      <button class="x" type="button" data-act="close" data-t-aria="close" aria-label="${esc(t('close'))}">${icon('x', 18)}</button>
    </div>
    <div class="bd" role="log" aria-live="polite" aria-relevant="additions">
      <p class="notice panel-only" data-t="notice">${esc(t('notice'))}</p>
    </div>
    <form class="ft">
      <div class="inp">
        <input type="text" autocomplete="off" maxlength="500" aria-label="${esc(t('placeholder'))}" placeholder="${esc(t('placeholder'))}">
        <button class="send" type="submit" data-t-aria="send" aria-label="${esc(t('send'))}" disabled>${icon('up', 16, 2)}</button>
      </div>
    </form>
    <p class="fnote full-only" data-t="fullNotice">${esc(t('fullNotice'))}</p>
  </section>
  <button class="schip" type="button" tabindex="-1" hidden>${avatar(18)}<span data-t="chip">${esc(t('chip'))}</span></button>
  <div class="sp" role="listbox" aria-label="${esc(cfg.name)}" hidden>
    <div class="opt" role="option" aria-selected="true">${avatar(32)}<span class="tx"><span class="a"></span><span class="b" data-t="askSub">${esc(t('askSub'))}</span></span><span class="k" data-t="enter">${esc(t('enter'))}</span></div>
  </div>
</div>`;

      const $ = (s) => root.querySelector(s);
      this.$launcher = $('.launcher');
      this.$backdrop = $('.backdrop');
      this.$win = $('.win');
      this.$body = $('.bd');
      this.$form = $('.ft');
      this.$input = $('.ft input');
      this.$send = $('.send');
      this.$chip = $('.schip');
      this.$pop = $('.sp');
      this.$opt = $('.opt');
      this.greeting = '';

      this.$launcher.addEventListener('click', () => this.open());
      this.$backdrop.addEventListener('click', () => this.close());
      root.querySelector('[data-act=close]').addEventListener('click', () => this.close());
      root.querySelector('[data-act=small]').addEventListener('click', () => this.setMode('panel'));
      root.querySelector('[data-act=reset]').addEventListener('click', () => this.reset());
      this.$input.addEventListener('input', () => (this.$send.disabled = !this.$input.value.trim() || this.busy));
      this.$form.addEventListener('submit', (e) => {
        e.preventDefault();
        const text = this.$input.value;
        this.$input.value = '';
        this.$send.disabled = true;
        this.send(text);
      });
      this.$win.addEventListener('keydown', (e) => this.onKey(e));
    }

    connectedCallback() {
      this.attachSearch();
      if (!this.search) {
        document.addEventListener('focusin', (e) => {
          if (!this.search && e.target instanceof HTMLInputElement) this.attachSearch();
        }, true);
      }
      this.restore();
    }

    open({ query = '', mode, focus = true } = {}) {
      const q = String(query || '').trim();
      const target = mode || (q ? 'full' : this.mode === 'full' ? 'full' : 'panel');
      if (this.mode === 'closed') {
        this.lastFocus = document.activeElement;
      }
      this.setMode(target);
      if (q) {
        this.send(q);
      } else if (!this.history.length && !this.$body.querySelector('.msg')) {
        this.addBot({ reply: this.greeting || t('greeting') }, false);
        this.showStarters();
      }
      if (focus) this.$input.focus();
    }

    close() {
      this.setMode('closed');
      const back = this.lastFocus && this.lastFocus.isConnected ? this.lastFocus : this.$launcher;
      back.focus();
    }

    reset() {
      this.run = (this.run || 0) + 1;
      if (this.controller) this.controller.abort('reset');
      this.busy = false;
      this.$send.disabled = true;
      this.history = [];
      this.conversation = null;
      session.remove();
      this.$body.querySelectorAll(':scope > :not(.notice)').forEach((n) => n.remove());
      this.$input.value = '';
      this.$input.focus();
    }

    setMode(mode) {
      this.mode = mode;
      if (this.search) this.placeChip();
      const open = mode !== 'closed';
      this.$win.hidden = !open;
      this.$launcher.hidden = open || this.showLauncher === false;
      this.$backdrop.hidden = mode !== 'full';
      if (open) {
        this.$win.dataset.mode = mode;
        this.$win.setAttribute('aria-modal', mode === 'full' ? 'true' : 'false');
        const ph = t(mode === 'full' ? 'fullPlaceholder' : 'placeholder');
        this.$input.placeholder = ph;
        this.$input.setAttribute('aria-label', ph);
        this.scroll();
      }
    }

    onKey(e) {
      if (e.key === 'Escape') {
        e.stopPropagation();
        this.close();
        return;
      }
      if (e.key !== 'Tab' || this.mode !== 'full') return;
      const items = [...this.$win.querySelectorAll('button:not([disabled]), a[href], input')].filter((el) => el.offsetParent !== null);
      if (!items.length) return;
      const first = items[0];
      const last = items[items.length - 1];
      const active = this.shadowRoot.activeElement;
      if (e.shiftKey && active === first) {
        e.preventDefault();
        last.focus();
      } else if (!e.shiftKey && active === last) {
        e.preventDefault();
        first.focus();
      }
    }

    async send(raw) {
      const text = String(raw || '').trim().slice(0, 4000);
      if (!text || this.busy) return;

      this.$body.querySelectorAll('.chips').forEach((n) => n.remove());
      this.append(`<p class="msg u">${esc(text)}</p>`);
      const typing = this.append(
        `<p class="msg b typing" aria-label="${esc(t('typing'))}"><span class="dots" aria-hidden="true"><i></i><i></i><i></i></span></p>`,
      );
      this.busy = true;
      this.$send.disabled = true;

      // Each send is one run: "New search" aborts it, and answers of an earlier run are ignored.
      const run = (this.run = (this.run || 0) + 1);
      const controller = new AbortController();
      this.controller = controller;
      let watchdog = 0;
      const stillQuiet = () => {
        clearTimeout(watchdog);
        watchdog = setTimeout(() => controller.abort('stalled'), STALL_MS);
      };
      const current = () => {
        if (run !== this.run) throw new Error('stale');
      };

      const clientMessageId = uuid();
      let bubble = null;
      let extras = {};
      try {
        if (!cfg.api || !cfg.shopKey) throw new Error('not-connected');

        for (let attempt = 0; ; attempt++) {
          bubble?.remove();
          bubble = null;
          extras = {};
          stillQuiet();
          let response = await this.post(text, clientMessageId, controller.signal);
          current();
          if (response.status === 401) {
            this.conversation = null;
            session.remove();
            response = await this.post(text, clientMessageId, controller.signal);
          }
          if (response.status === 409 && attempt < 5) {
            await sleep(1500);
            continue;
          }
          if (response.status === 403) throw new Error('not-connected');
          if (response.status === 404) throw new Error('unavailable');
          if (response.status === 429) throw new Error('busy');
          if (!response.ok || !response.body) throw new Error('http-' + response.status);

          let ended = false;
          try {
            await readEvents(response.body, (event, data) => {
              current();
              stillQuiet();
              if (event === 'token') {
                if (!bubble) {
                  typing.hidden = true;
                  bubble = this.append('<p class="msg b"></p>');
                }
                bubble.textContent += data.text || '';
                this.scroll();
              } else if (event === 'tool_result' && data.status === 'success') {
                extras.cards = (extras.cards || []).concat(cardsFrom(data));
                extras.tools = (extras.tools || []).concat([data]);
              } else if (event === 'end') {
                ended = true;
                extras.messageId = data.messageId;
              } else if (event === 'error') {
                throw new Error(['busy', 'assistant_busy', 'budget_exhausted'].includes(data.code) ? 'busy' : 'server');
              }
            });
          } catch (streamError) {
            if (!ended && attempt < 1 && !(streamError instanceof Error && ['busy', 'server'].includes(streamError.message))) continue;
            throw streamError;
          }
          if (!ended && attempt < 1) continue;
          break;
        }

        clearTimeout(watchdog);
        current();
        typing.remove();
        if (!bubble) throw new Error('empty');
        extras.cards = await this.localCards(extras.cards || []);
        current();
        this.addBot(extras);
        cardStore.save(extras.messageId, extras.cards || []);
        for (const result of extras.tools || []) await this.runTool(result);
      } catch (error) {
        clearTimeout(watchdog);
        if (run !== this.run) return;
        typing.remove();
        bubble?.remove();
        const reason = controller.signal.aborted ? 'stalled' : error && error.message;
        const text = { 'not-connected': 'notConnected', unavailable: 'unavailable', busy: 'busy', stalled: 'stalled' }[reason] || 'error';
        this.addBot({ reply: t(text) }, false);
      } finally {
        if (run === this.run) {
          this.busy = false;
          this.$send.disabled = !this.$input.value.trim();
        }
      }
    }

    // Product cards from X-Commerce come from one shop domain. They are reloaded from the shopper's own
    // domain, so names, prices and links match the shopper's language and currency.
    async localCards(cards) {
      const ids = cards.map((c) => c.id).filter(Boolean);
      if (!ids.length || !cfg.tools || !canUse('products')) return cards;
      try {
        const result = await this.shop('/products?ids=' + encodeURIComponent(ids.slice(0, 6).join(',')));
        const local = new Map(((result && result.products) || []).map((p) => [String(p.id), cardFor(p)]));
        return cards.map((c) => local.get(c.id) || c);
      } catch (e) {
        return cards;
      }
    }

    async post(text, clientMessageId, signal) {
      if (!this.conversation) {
        const started = await fetch(`${cfg.api}/shops/${encodeURIComponent(cfg.shopKey)}/conversations`, {
          method: 'POST',
          signal,
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify(
            Object.fromEntries(
              Object.entries({ locale: cfg.locale.replace('_', '-'), pageUrl: pageAddress(), visitorId: visitor.load() }).filter(([, v]) => v),
            ),
          ),
        });
        if (!started.ok) return started;
        const data = await started.json();
        this.conversation = { id: data.conversationId, token: data.sessionToken, expiresAt: data.expiresAt };
        visitor.save(data.visitorId);
        session.save(this.conversation);
      }

      return fetch(`${cfg.api}/conversations/${encodeURIComponent(this.conversation.id)}/messages`, {
        method: 'POST',
        signal,
        headers: {
          'Content-Type': 'application/json',
          Accept: 'text/event-stream',
          Authorization: `Bearer ${this.conversation.token}`,
        },
        body: JSON.stringify({ clientMessageId, text, ...(productPage() ? { productPage: productPage() } : {}) }),
      });
    }

    async restore() {
      const saved = session.load();
      if (!saved || !cfg.api) return;
      try {
        const response = await fetch(`${cfg.api}/conversations/${encodeURIComponent(saved.id)}/messages`, {
          headers: { Accept: 'application/json', Authorization: `Bearer ${saved.token}` },
        });
        if (!response.ok) {
          session.remove();
          return;
        }
        const data = await response.json();
        if (this.conversation || this.busy) return;
        this.conversation = saved;
        (data.items || []).forEach((m) => {
          if (m.sender === 'visitor') {
            this.append(`<p class="msg u">${esc(m.text)}</p>`);
          } else {
            this.addBot({ reply: m.text, cards: cardStore.get(m.id) || cardsFrom({ data: { products: m.products } }) });
          }
        });
      } catch (e) {
      }
    }

    setStatus(key) {
      const status = this.shadowRoot.querySelector('.st [data-t]');
      if (status) status.dataset.t = key;
      this.shadowRoot.querySelector('.st').dataset.state = key;
    }

    relabel() {
      const root = this.shadowRoot;
      root.querySelectorAll('[data-t]').forEach((n) => (n.textContent = t(n.dataset.t)));
      root.querySelectorAll('[data-t-aria]').forEach((n) => n.setAttribute('aria-label', t(n.dataset.tAria)));
      const ph = t(this.mode === 'full' ? 'fullPlaceholder' : 'placeholder');
      this.$input.placeholder = ph;
      this.$input.setAttribute('aria-label', ph);
    }

    applyConfig(config) {
      if (!config) return;
      const root = this.shadowRoot;
      if (config.assistantName) {
        cfg.name = config.assistantName;
        root.querySelectorAll('.nm').forEach((n) => (n.textContent = config.appearance?.chatTitle || config.assistantName));
      }
      // The shop's language wins; the assistant's main language is used only when the widget has no texts for it.
      const language = String(config.language || '').slice(0, 2).toLowerCase();
      if (!TEXT[lang] && TEXT[language]) lang = language;
      this.setStatus('status');
      this.relabel();
      if (config.persona?.greeting) this.greeting = config.persona.greeting;
      if (config.aiNotice) {
        root.querySelectorAll('.notice, .fnote').forEach((n) => (n.textContent = config.aiNotice));
      }
      const look = config.appearance || {};
      if (look.launcherText) root.querySelector('.launcher .lt').textContent = look.launcherText;
      if (/^#[0-9a-f]{3,8}$/i.test(look.colour || '')) this.style.setProperty('--xc-accent', look.colour);
      if (look.position === 'left' || look.position === 'right') this.setAttribute('data-position', look.position);
      if (look.showChatButton === false) this.$launcher.hidden = true;
      this.showLauncher = look.showChatButton !== false;
      if (config.capabilities && typeof config.capabilities === 'object') capabilities = config.capabilities;
      if (look.showInSearch === false) this.dropSearch();
      const paths = Array.isArray(look.pagePaths) ? look.pagePaths.filter((p) => typeof p === 'string' && p) : [];
      if (paths.length && !paths.some((p) => location.pathname.startsWith(p))) {
        this.disable();
        return;
      }
      if (look.openOnFirstVisit === true && firstVisit && this.mode === 'closed') this.open({ focus: false });
      if (this.$body.querySelector('[data-starters]')) this.showStarters();
    }

    addBot(data, withExtras = true) {
      if (data.reply) {
        this.append(`<p class="msg b">${esc(data.reply)}</p>`);
      }
      if (!withExtras) return;

      const cards = Array.isArray(data.cards) ? data.cards.slice(0, 3) : [];
      if (cards.length) {
        this.append(
          `<div class="cards">${cards
            .map((c) => {
              const url = safeUrl(c.url);
              const img = safeUrl(c.image);
              const inner = `${img ? `<img class="img" src="${esc(img)}" alt="${esc(c.title)}" loading="lazy">` : ''}<span class="tx"><span class="t">${esc(c.title)}</span>${
                c.subtitle ? `<span class="s">${esc(c.subtitle)}</span>` : ''
              }${c.meta ? `<span class="m">${esc(c.meta)}</span>` : ''}</span>${c.action ? `<span class="act">${esc(c.action)}</span>` : ''}`;
              if (c.productId) {
                const body = inner.replace(/<span class="act">[\s\S]*<\/span>$/, '');
                return `<div class="card">${url ? `<a class="cl" href="${esc(url)}">${body}</a>` : body}<span class="acts">${
                  url ? `<a class="act alt" href="${esc(url)}">${esc(c.action)}</a>` : ''
                }<button class="act" type="button" data-add="${esc(c.productId)}">${esc(t('addToCart'))}</button></span></div>`;
              }
              return url ? `<a class="card" href="${esc(url)}">${inner}</a>` : `<div class="card">${inner}</div>`;
            })
            .join('')}</div>`,
        );
        this.$body.lastElementChild.querySelectorAll('[data-add]').forEach((button) =>
          button.addEventListener('click', () => this.addToCart(button.dataset.add, 1, button)),
        );
      }
      if (data.note) {
        this.append(`<p class="note">${esc(data.note)}</p>`);
      }
      const suggestions = Array.isArray(data.suggestions) ? data.suggestions.slice(0, 4) : [];
      if (suggestions.length) {
        const row = this.append(`<div class="chips">${suggestions.map((s) => `<button class="chip" type="button">${esc(s)}</button>`).join('')}</div>`);
        row.querySelectorAll('.chip').forEach((chip) => chip.addEventListener('click', () => this.send(chip.textContent)));
      }
    }

    async runTool(result) {
      const data = (result && result.data) || {};
      try {
        switch (result.tool) {
          case 'addToCart': {
            // X-Commerce sends the offer as data.confirmation; the shopper confirms it with the button.
            const offer = data.confirmation;
            if (
              canUse('cart') &&
              offer &&
              typeof offer.productId === 'string' &&
              /^[a-zA-Z0-9_-]{1,128}$/.test(offer.productId) &&
              Number.isInteger(offer.quantity) &&
              offer.quantity >= 1 &&
              offer.quantity <= 99
            ) {
              await this.offerToCart(offer.productId, offer.quantity);
            }
            break;
          }
          case 'checkout':
            if (canUse('checkout')) this.showCart((await this.shop('/cart')).cart, true);
            break;
          case 'lookUpOrders':
            if (canUse('orders')) this.showOrders(await this.shop('/orders'));
            break;
          case 'contactForm':
            if (canUse('contact')) this.showContactForm(data);
            break;
          case 'handover':
            // Nobody takes over the chat: the shopper can write to the team instead.
            if (canUse('contact')) {
              this.append(`<p class="note">${esc(t('handover'))}</p>`);
              this.showContactForm(data);
            } else {
              this.append(`<p class="note">${esc(t('handoverNoForm'))}</p>`);
            }
            break;
          default:
            break;
        }
      } catch (e) {
        this.append(`<p class="note">${esc(t(e && e.message === 'assistant_unavailable' ? 'unavailable' : 'toolFailed'))}</p>`);
      }
    }

    // Calls to the site's own tool endpoints. A call that hangs is stopped after SHOP_TIMEOUT_MS, so the caller's
    // fallback (keep X-Commerce's cards, show the contact form error) can take over.
    async shop(path, body) {
      const url = new URL(cfg.tools + path, location.href);
      if (cfg.siteLocale && !url.searchParams.has('locale')) url.searchParams.set('locale', cfg.siteLocale);
      const controller = new AbortController();
      const timer = setTimeout(() => controller.abort(), SHOP_TIMEOUT_MS);
      try {
        const response = await fetch(url.toString(), {
          method: body ? 'POST' : 'GET',
          credentials: 'same-origin',
          signal: controller.signal,
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(body ? { 'Content-Type': 'application/json' } : {}) },
          ...(body ? { body: JSON.stringify(body) } : {}),
        });
        const json = await response.json().catch(() => ({}));
        if (!response.ok) {
          const error = new Error(json.error || 'http-' + response.status);
          error.data = json;
          throw error;
        }
        return json;
      } catch (error) {
        if (controller.signal.aborted) throw Object.assign(new Error('timeout'), { data: {} });
        throw error;
      } finally {
        clearTimeout(timer);
      }
    }

    async offerToCart(productId, quantity) {
      let name = '';
      try {
        const result = await this.shop('/products?ids=' + encodeURIComponent(productId));
        name = (result && result.products && result.products[0] && result.products[0].name) || '';
      } catch (e) {
      }
      const box = this.append(`<div class="box"><span class="h">${esc(name ? t('offer', { qty: quantity, product: name }) : t('addToCart'))}</span>
<div class="btns"><button class="btn p" type="button">${esc(t('addToCart'))}</button></div></div>`);
      const button = box.querySelector('button');
      button.addEventListener('click', () => this.addToCart(productId, quantity, button));
    }

    async addToCart(productId, quantity, button) {
      if (!canUse('cart') || !productId) return;
      if (button) button.disabled = true;
      try {
        const result = await this.shop('/cart', { productId, quantity });
        if (!result.added) {
          const error = new Error('not-added');
          error.data = result;
          throw error;
        }
        if (button) button.textContent = t('added');
        this.showCart(result.cart, false);
        document.dispatchEvent(new CustomEvent('solu1-x-commerce:cart-updated', { detail: result.cart }));
        try {
          (window.PluginManager?.getPluginInstances?.('CartWidget') || []).forEach((widget) => widget.fetch && widget.fetch());
        } catch (e) {
        }
      } catch (e) {
        if (button) button.disabled = false;
        const data = (e && e.data) || {};
        const reason = (Array.isArray(data.messages) && data.messages[0]) || data.message || t('addFailed');
        const url = safeUrl(data.url);
        this.append(`<p class="note">${esc(reason)}${url ? ` <a href="${esc(url)}">${esc(t('view'))}</a>` : ''}</p>`);
      }
    }

    showCart(cart, forCheckout) {
      if (!cart) return;
      this.$body.querySelectorAll('.box[data-cart]').forEach((n) => n.remove());
      if (!cart.items || !cart.items.length) {
        this.append(`<p class="note">${esc(t('cartEmpty'))}</p>`);
        return;
      }
      const rows = cart.items
        .slice(0, 6)
        .map((i) => `<div class="row"><span>${esc(i.quantity)} × ${esc(i.name)}</span><span>${esc(money(i.totalCents, cart.currency))}</span></div>`)
        .join('');
      const cartUrl = safeUrl(cart.cartUrl);
      const checkoutUrl = safeUrl(cart.checkoutUrl);
      this.append(`<div class="box" data-cart><span class="h">${esc(t(cart.count === 1 ? 'cartTitleOne' : 'cartTitle', { n: cart.count }))}</span>${rows}
<div class="row tot"><span>${esc(t('total'))}</span><span>${esc(money(cart.totalCents, cart.currency))}</span></div>
<div class="btns">${checkoutUrl && allowed('checkout') ? `<a class="btn p" href="${esc(checkoutUrl)}">${esc(t('checkout'))}</a>` : ''}${
        cartUrl && !forCheckout ? `<a class="btn s" href="${esc(cartUrl)}">${esc(t('viewCart'))}</a>` : ''
      }</div></div>`);
    }

    showOrders(result) {
      if (!result.signedIn) {
        const login = safeUrl(result.loginUrl);
        this.append(`<div class="box"><span>${esc(t('signInOrders'))}</span>${
          login ? `<div class="btns"><a class="btn p" href="${esc(login)}">${esc(t('signIn'))}</a></div>` : ''
        }</div>`);
        return;
      }
      if (!result.orders || !result.orders.length) {
        this.append(`<p class="note">${esc(t('noOrders'))}</p>`);
        return;
      }
      const date = (iso) => {
        try {
          return new Date(iso).toLocaleDateString(cfg.locale.replace('_', '-'));
        } catch (e) {
          return '';
        }
      };
      const orders = result.orders
        .map((o) => `<div class="ord"><div class="row"><span class="h">${esc(t('order', { n: o.number }))}</span><span>${esc(
          o.currency ? money(o.totalCents, o.currency) : '',
        )}</span></div><span class="mu">${esc([date(o.date), o.status, o.deliveryStatus].filter(Boolean).join(' · '))}</span>${
          o.trackingCodes && o.trackingCodes.length ? `<span class="mu">${esc(t('tracking'))}: ${esc(o.trackingCodes.join(', '))}</span>` : ''
        }</div>`)
        .join('');
      const all = safeUrl(result.accountUrl);
      this.append(`<div class="box"><span class="h">${esc(t('ordersTitle'))}</span>${orders}${
        all ? `<div class="btns"><a class="btn s" href="${esc(all)}">${esc(t('allOrders'))}</a></div>` : ''
      }</div>`);
    }

    showContactForm(data) {
      const box = this.append(`<form class="box" novalidate><span class="h">${esc(t('contactTitle'))}</span>
<label>${esc(t('fName'))}<input name="name" autocomplete="name" maxlength="100"></label>
<label>${esc(t('fEmail'))}<input name="email" type="email" autocomplete="email" maxlength="200"></label>
<label>${esc(t('fPhone'))}<input name="phone" type="tel" autocomplete="tel" maxlength="40"></label>
<label>${esc(t('fMessage'))}<textarea name="message" maxlength="2000"></textarea></label>
<label class="ok mu"><input name="privacy" type="checkbox">${esc(t('contactPrivacy'))}</label><span class="err" hidden></span>
<div class="btns"><button class="btn p" type="submit">${esc(t('sendForm'))}</button></div></form>`);
      const field = (name) => box.querySelector(`[name=${name}]`);
      if (data && data.request) field('message').value = String(data.request);
      box.addEventListener('submit', async (e) => {
        e.preventDefault();
        const submit = box.querySelector('[type=submit]');
        const error = box.querySelector('.err');
        box.querySelectorAll('.bad').forEach((n) => n.classList.remove('bad'));
        box.querySelectorAll('[aria-invalid]').forEach((n) => n.removeAttribute('aria-invalid'));
        box.querySelectorAll('.ferr').forEach((n) => n.remove());
        error.hidden = true;
        submit.disabled = true;
        const values = Object.fromEntries(['name', 'email', 'phone', 'message'].map((name) => [name, field(name).value.trim()]));
        const privacy = field('privacy').checked;
        try {
          if (!privacy) {
            throw Object.assign(new Error('invalid'), { data: { fields: ['privacy'] } });
          }
          const sent = await this.shop('/contact', { ...values, privacy, subject: data && data.subject });
          if (Array.isArray(sent)) {
            // Shopware 6.7 answers a failed captcha with a list of alerts instead of an error status.
            const captcha = sent.some((a) => a && a.error === 'invalid_captcha');
            throw Object.assign(new Error(captcha ? 'captcha' : 'not-sent'), { data: {} });
          }
          box.replaceWith(Object.assign(document.createElement('p'), { className: 'note', textContent: t('contactSent') }));
        } catch (failure) {
          submit.disabled = false;
          const fields = (failure.data && failure.data.fields) || [];
          // Shopware 6.6 answers a failed captcha with 403 and this error code.
          const captcha =
            failure.message === 'captcha' ||
            ((failure.data && failure.data.errors) || []).some((e) => e && e.code === 'FRAMEWORK__INVALID_CAPTCHA_VALUE');
          const map = { name: 'name', firstName: 'name', lastName: 'name', message: 'message', comment: 'message', email: 'email', phone: 'phone' };
          [...new Set(fields.map((f) => (f === 'privacy' ? 'privacy' : map[f])).filter(Boolean))].forEach((name) => {
            const input = field(name);
            const target = name === 'privacy' ? input.closest('label') : input;
            target.classList.add('bad');
            input.setAttribute('aria-invalid', 'true');
            const hint = Object.assign(document.createElement('span'), {
              className: 'ferr',
              textContent: t(name === 'privacy' ? 'privacyRequired' : 'invalidField'),
            });
            hint.id = `xc-err-${name}-${Date.now()}`;
            input.setAttribute('aria-describedby', hint.id);
            target.after(hint);
          });
          error.textContent = t(
            fields.length ? 'formInvalid' : failure.message === 'too_many' ? 'formTooMany' : captcha ? 'formCaptcha' : 'toolFailed',
          );
          error.hidden = false;
        }
      });
      field('name').focus();
    }

    showStarters() {
      this.$body.querySelectorAll('[data-starters]').forEach((n) => n.remove());
      if (this.$body.querySelector('.msg.u')) return;
      const on = (capability) => capabilities?.[capability] !== false;
      const shop = canUse('cart');
      const product = pageProduct();
      const search = capabilities ? capabilities.findProducts !== false : shop;
      const vars = product ? { product: product.name } : {};
      const starters = product && search ? [
        { label: 'startProduct', send: 'startProductText' },
        Array.isArray(product.options) && product.options.length && { label: 'startOptions', send: 'startOptionsText' },
        { label: 'startSimilar', send: 'startSimilarText' },
        allowed('handover') && { label: 'startHuman', send: 'startHumanText' },
      ].filter(Boolean).slice(0, 4) : [
        search && { label: 'startFind', fill: 'startFindText' },
        canUse('orders') && { label: 'startOrder', send: 'startOrder' },
        on('answerQuestions') && (shop
          ? { label: 'startShipping', send: 'startShippingText' }
          : { label: 'startAbout', send: 'startAbout' }),
        allowed('handover') && { label: 'startHuman', send: 'startHumanText' },
        canUse('contact') && { label: 'startContact', send: 'startContactText' },
      ].filter(Boolean).slice(0, 4);
      if (!starters.length) return;

      const row = this.append(`<div class="chips" data-starters>${starters
        .map((s, i) => `<button class="chip" type="button" data-i="${i}">${esc(t(s.label))}</button>`)
        .join('')}</div>`);
      row.querySelectorAll('.chip').forEach((chip) => chip.addEventListener('click', () => {
        const starter = starters[Number(chip.dataset.i)];
        if (starter.send) {
          this.send(t(starter.send, vars));
          return;
        }
        this.$input.value = t(starter.fill);
        this.$input.dispatchEvent(new Event('input'));
        this.$input.focus();
        this.$input.setSelectionRange(this.$input.value.length, this.$input.value.length);
      }));
    }

    append(html) {
      const tpl = document.createElement('template');
      tpl.innerHTML = html.trim();
      const node = tpl.content.firstChild;
      this.$body.appendChild(node);
      this.scroll();
      return node;
    }

    scroll() {
      this.$body.scrollTop = this.$body.scrollHeight;
    }

    attachSearch() {
      if (this.search || cfg.search === 'off') return;

      const input = findSearchInput(cfg.search);
      if (!input) return;

      // The assistant row starts unselected: Enter searches the shop, arrow keys or a click choose the assistant.
      const state = { input, selected: false, padding: input.style.paddingRight, visible: false };
      this.search = state;
      this.$opt.addEventListener('mousedown', (e) => e.preventDefault());
      this.$opt.addEventListener('click', () => this.askFromSearch());
      this.$chip.addEventListener('mousedown', (e) => e.preventDefault());
      this.$chip.addEventListener('click', () => this.askFromSearch());

      const update = () => {
        if (this.search !== state) return;
        const q = input.value.trim();
        if (q.length < 2 || this.mode === 'full') {
          this.hideSearch();
          return;
        }
        this.$opt.querySelector('.a').textContent = t('ask', { q });
        this.$opt.setAttribute('aria-selected', String(state.selected));
        this.$pop.hidden = !cfg.searchPopup;
        state.visible = true;
        this.placeSearch();
      };

      input.addEventListener('input', () => {
        state.selected = false;
        update();
      });
      input.addEventListener('focus', update);
      input.addEventListener('blur', () => setTimeout(() => this.hideSearch(), 120));
      input.addEventListener('search', () => this.placeChip());
      if (input.form) input.form.addEventListener('reset', () => setTimeout(() => this.placeChip(), 0));
      input.addEventListener('keydown', (e) => {
        if (!state.visible || !cfg.searchPopup) return;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
          e.preventDefault();
          state.selected = !state.selected;
          this.$opt.setAttribute('aria-selected', String(state.selected));
        } else if (e.key === 'Enter' && state.selected) {
          e.preventDefault();
          e.stopPropagation();
          this.askFromSearch();
        } else if (e.key === 'Escape') {
          this.hideSearch();
        }
      });
      const reposition = () => (state.visible ? this.placeSearch() : this.placeChip());
      window.addEventListener('scroll', reposition, { passive: true });
      window.addEventListener('resize', reposition, { passive: true });
      this.placeChip();
      if (cfg.searchMerge) this.attachMerge(input);
      window.addEventListener('load', () => this.placeChip(), { once: true });
      if (document.fonts && document.fonts.ready) document.fonts.ready.then(() => this.placeChip());
    }

    attachMerge(input) {
      const state = { selected: false, row: null };
      const listFor = () => {
        const id = input.getAttribute('aria-controls');
        const byId = id && document.getElementById(id);
        if (byId) return byId;
        const scope = input.form || input.parentElement;
        return scope && scope.querySelector('[role=listbox], .search-suggest-container');
      };
      const paint = () => {
        if (!state.row) return;
        state.row.classList.toggle('is-selected', state.selected);
        state.row.setAttribute('aria-selected', String(state.selected));
      };
      const inject = () => {
        if (cfg.search === 'off') return;
        const list = listFor();
        const q = input.value.trim();
        if (!list || q.length < 2 || this.mode === 'full') return;
        let row = list.querySelector(':scope > .xc-ask');
        if (!row) {
          const tag = list.tagName === 'UL' || list.tagName === 'OL' ? 'li' : 'div';
          row = document.createElement(tag);
          // Styled by the plugin's storefront SCSS (solu1-x-commerce-ask*), so themes can change it.
          row.className = 'xc-ask solu1-x-commerce-ask';
          row.setAttribute('role', 'option');
          row.setAttribute('aria-selected', 'false');
          row.innerHTML = `<div class="solu1-x-commerce-ask-inner">`
            + `<span aria-hidden="true" class="solu1-x-commerce-ask-avatar"><img class="solu1-x-commerce-ask-avatar-img" src="${assetBase}mia.jpg" alt=""></span>`
            + `<span class="solu1-x-commerce-ask-text">`
            + `<span class="xc-ask-q solu1-x-commerce-ask-q"></span>`
            + `<span class="solu1-x-commerce-ask-sub">${esc(t('askSubShop'))}</span></span>`
            + `<span class="solu1-x-commerce-ask-key">${esc(t('enter'))}</span></div>`;
          row.addEventListener('mousedown', (e) => e.preventDefault());
          row.addEventListener('click', (e) => {
            e.preventDefault();
            this.askFromSearch();
          });
          const label = document.createElement(tag);
          label.className = 'xc-ask-label solu1-x-commerce-ask-label';
          label.textContent = t('results');
          list.prepend(row, label);
        }
        state.row = row;
        const text = t('ask', { q });
        const line = row.querySelector('.xc-ask-q');
        if (line.textContent !== text) line.textContent = text;
        paint();
      };

      input.addEventListener('input', () => {
        state.selected = false;
        inject();
      });
      input.addEventListener('focus', () => {
        state.selected = false;
        paint();
      });
      new MutationObserver(inject).observe(input.form || document.body, { childList: true, subtree: true });
      window.addEventListener('keydown', (e) => {
        if (cfg.search === 'off' || e.target !== input || !state.row || !state.row.isConnected) return;
        if (e.key === 'Enter' && state.selected && input.value.trim().length >= 2) {
          e.preventDefault();
          e.stopImmediatePropagation();
          this.askFromSearch();
        } else if (e.key === 'ArrowDown' && state.selected) {
          state.selected = false;
          paint();
        } else if (e.key === 'ArrowDown' && !listFor().querySelector('.is-active, [aria-selected=true]')) {
          // The first arrow key from the search field selects the assistant row at the top of the list.
          e.preventDefault();
          e.stopImmediatePropagation();
          state.selected = true;
          paint();
        } else if (e.key === 'ArrowUp' && !state.selected && !listFor().querySelector('.is-active, [aria-selected=true]')) {
          state.selected = true;
          paint();
        }
      }, true);
    }

    placeSearch() {
      const { input } = this.search;
      const r = input.getBoundingClientRect();
      const width = Math.max(r.width, Math.min(520, window.innerWidth - 16));
      const left = Math.min(r.left, window.innerWidth - width - 8);
      Object.assign(this.$pop.style, { left: `${Math.max(8, left)}px`, top: `${r.bottom + 8}px`, width: `${width}px` });
      this.placeChip();
    }

    placeChip() {
      if (!this.search) return;
      const { input } = this.search;
      const r = input.getBoundingClientRect();
      const empty = cfg.searchMerge && input.value.trim() === '';
      if (empty || this.mode === 'full' || !input.getClientRects().length || r.width < 240) {
        this.$chip.hidden = true;
        input.style.paddingRight = this.search.padding;
        return;
      }
      this.$chip.hidden = false;
      const chipWidth = this.$chip.offsetWidth;
      Object.assign(this.$chip.style, { left: `${r.right - chipWidth - 7}px`, top: `${r.top + (r.height - 26) / 2}px` });
      input.style.paddingRight = `${chipWidth + 14}px`;
    }

    offline() {
      this.setStatus('offline');
      this.relabel();
    }

    disable() {
      this.dropSearch();
      if (this.mode !== 'closed') this.setMode('closed');
      this.style.display = 'none';
    }

    dropSearch() {
      cfg.search = 'off';
      document.querySelectorAll('.xc-ask, .xc-ask-label').forEach((n) => n.remove());
      if (!this.search) return;
      this.hideSearch();
      this.$chip.hidden = true;
      this.search.input.style.paddingRight = this.search.padding;
      this.search = null;
    }

    hideSearch() {
      if (!this.search) return;
      this.search.visible = false;
      this.$pop.hidden = true;
      this.placeChip();
    }

    askFromSearch() {
      if (!this.search) return;
      const q = this.search.input.value.trim();
      this.hideSearch();
      this.search.input.blur();
      this.open(q ? { query: q, mode: 'full' } : {});
    }
  }

  function findSearchInput(setting) {
    const visible = (el) => !!(el && el.getClientRects().length);
    if (setting && setting !== 'auto') {
      try {
        const el = document.querySelector(setting);
        return visible(el) ? el : null;
      } catch (e) {
        return null;
      }
    }
    const selectors = [
      'form[role=search] input:not([type=hidden]):not([type=submit]):not([type=button])',
      'input[type=search]',
      'form input[name=q]',
      'form input[name=query]',
      'form input[name=search]',
      'form input[name=s]',
    ];
    for (const selector of selectors) {
      for (const el of document.querySelectorAll(selector)) {
        if (visible(el)) return el;
      }
    }
    return null;
  }

  let firstVisit = false;

  // Set by the plugin after a logout, so the next person on this browser does not see the conversation.
  const LOGOUT_COOKIE = 'solu1-x-commerce-logout';
  const forgetAfterLogout = () => {
    if (!document.cookie.split(';').some((part) => part.trim() === LOGOUT_COOKIE + '=1')) return;
    session.remove();
    cardStore.clear();
    storage('localStorage').remove(visitor.key());
    document.cookie = `${LOGOUT_COOKIE}=; Max-Age=0; path=/; SameSite=Lax`;
  };

  // The chat button sits where the cookie banner shows its buttons, so it is hidden while the banner is open.
  // Shopware opens the banner with a script, sometimes after the widget has started, so the banner is watched.
  const followCookieBanner = (el) => {
    const banner = document.querySelector('.cookie-permission-container');
    if (!banner) return;
    const update = () => {
      const open = banner.isConnected && banner.getClientRects().length > 0 && getComputedStyle(banner).display !== 'none';
      el.style.visibility = open ? 'hidden' : '';
    };
    new MutationObserver(update).observe(banner, { attributes: true, attributeFilter: ['class', 'style', 'hidden'] });
    document.addEventListener('hideCookieBar', () => setTimeout(update, 0));
    window.addEventListener('load', update, { once: true });
    update();
  };

  function boot() {
    forgetAfterLogout();
    loadFont();
    if (!customElements.get('solu1-x-commerce-chat')) {
      customElements.define('solu1-x-commerce-chat', XCommerceChat);
    }
    let el = document.querySelector('solu1-x-commerce-chat');
    if (!el) {
      el = document.createElement('solu1-x-commerce-chat');
      document.body.appendChild(el);
    }
    followCookieBanner(el);

    const seenKey = 'solu1-x-commerce:seen:' + cfg.shopKey;
    firstVisit = !storage('localStorage').get(seenKey);
    storage('localStorage').set(seenKey, '1');

    if (cfg.api && cfg.shopKey) {
      fetch(`${cfg.api}/shops/${encodeURIComponent(cfg.shopKey)}/heartbeat`, { headers: { Accept: 'application/json' } }).catch(() => {});
      fetch(`${cfg.api}/shops/${encodeURIComponent(cfg.shopKey)}/config`, { headers: { Accept: 'application/json' } })
        .then((r) => {
          if (r.status === 404 || r.status === 403) el.disable();
          return r.ok ? r.json() : null;
        })
        .then((config) => {
          if (config) el.applyConfig(config);
          else el.offline();
        })
        .catch(() => el.offline());
    }

    const queued = window.Solu1XCommerce && Array.isArray(window.Solu1XCommerce.q) ? window.Solu1XCommerce.q : [];
    const api = {
      __ready: true,
      config: Object.freeze({ ...cfg }),
      open: (options) => el.open(options || {}),
      close: () => el.close(),
      ask: (query, options) => el.open({ ...(options || {}), query }),
    };
    window.Solu1XCommerce = api;
    queued.forEach(([method, ...args]) => typeof api[method] === 'function' && api[method](...args));
    document.dispatchEvent(new CustomEvent('solu1-x-commerce:ready'));
  }

  let started = false;
  const start = () => {
    if (started) return;
    started = true;
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', boot, { once: true });
    } else {
      boot();
    }
  };

  const consentCookie = cfg.consentCookie;
  const allowedValue = (value) => {
    if (value === '' || value === '0') return false;
    if (!cfg.consentWebsite) return true;
    try {
      const map = JSON.parse(decodeURIComponent(value));
      return Boolean(map) && Number(map[cfg.consentWebsite]) === 1;
    } catch (e) {
      return false;
    }
  };
  const hasConsent = () =>
    document.cookie.split(';').some((part) => {
      const [name, ...rest] = part.trim().split('=');
      return name === consentCookie && allowedValue(rest.join('='));
    });
  const consentChanged = (allowed) => {
    if (allowed) {
      start();
      return;
    }
    session.remove();
    storage('localStorage').remove(visitor.key());
    storage('localStorage').remove('solu1-x-commerce:seen:' + cfg.shopKey);
    if (started) location.reload();
  };

  if (!consentCookie) {
    start();
  } else {
    const recheck = () => setTimeout(() => {
      if (!started && hasConsent()) start();
    }, 0);
    document.addEventListener('CookieConfiguration_Update', (e) => {
      const detail = (e && e.detail) || {};
      if (Object.prototype.hasOwnProperty.call(detail, consentCookie)) consentChanged(Boolean(detail[consentCookie]));
      else recheck();
    });
    document.addEventListener('x-commerce:consent', (e) => consentChanged(Boolean(e && e.detail)));
    document.addEventListener('click', recheck, true);
    document.addEventListener('hideCookieBar', recheck);
    if (hasConsent()) start();
  }
})();
