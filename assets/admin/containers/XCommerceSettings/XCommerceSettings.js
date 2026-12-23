// @flow
import React, {useEffect, useMemo, useRef, useState} from 'react';
import {Requester} from 'sulu-admin-bundle/services';
import styles from './xCommerceSettings.scss';

const OVERVIEW_URL = '/admin/api/x-commerce/overview';
const CONNECTION_URL = '/admin/api/x-commerce/connection';
const SETTINGS_URL = '/admin/api/x-commerce/settings';
const FORBIDDEN = 'You do not have permission for this. Ask an administrator for the X-Commerce permission '
    + '(Settings › User roles).';

// Sulu answers a missing permission with 403, or 400 and a "not granted" message, depending on the project.
const failureText = (failure: Object, fallback: string): Promise<string> => {
    if (!failure || typeof failure.json !== 'function') {
        return Promise.resolve(fallback);
    }

    return failure.json()
        .then((body) => failure.status === 403 || /not granted/i.test(String(body && body.message))
            ? FORBIDDEN
            : (body && body.message) || fallback)
        .catch(() => (failure.status === 403 ? FORBIDDEN : fallback));
};
const LOGO_TILE = '/bundles/xcommercesulu/xc-logo-tile.jpg';
const STEP_MS = 250;

const STATUS = {
    idle: {label: 'Not tested yet', bg: '#f2f2f2', fg: '#525252'},
    testing: {label: 'Testing…', bg: '#eef2f8', fg: '#08204a'},
    connected: {label: 'Connected', bg: '#e6f4ec', fg: '#1e7b4b'},
    attention: {label: 'Needs attention', bg: '#fffaeb', fg: '#b54708'},
    failed: {label: 'Not connected', bg: '#fef3f2', fg: '#b42318'},
};

const MARK = {
    skipped: {mark: '–', bg: '#f2f2f2', fg: '#737373'},
    done: {mark: '✓', bg: '#e6f4ec', fg: '#1e7b4b'},
    bad: {mark: '!', bg: '#fef3f2', fg: '#b42318'},
    warn: {mark: '!', bg: '#fffaeb', fg: '#b54708'},
    idle: {mark: '', bg: '#f2f2f2', fg: '#737373'},
};

const CHECK_LABELS = [
    'Shop key and domain accepted',
    'Signing secret accepted',
    'Content readable',
    'Website ready',
];
const SITE_CHECKS = {'2': 'content', '3': 'website'};
const LEVEL_MARK = {ok: 'done', warn: 'warn', bad: 'bad'};

const Icon = ({paths, size = 16, color = 'currentColor'}: {color?: string, paths: Array<string>, size?: number}) => (
    <svg
        aria-hidden="true"
        fill="none"
        height={size}
        stroke={color}
        strokeLinecap="round"
        strokeLinejoin="round"
        strokeWidth="1.5"
        style={{display: 'block', flex: 'none'}}
        viewBox="0 0 24 24"
        width={size}
    >
        {paths.map((d) => <path d={d} key={d} />)}
    </svg>
);

const ICON_BACK = ['m15 18-6-6 6-6'];
const ICON_EYE = ['M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0',
    'M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6'];
const ICON_EYE_OFF = ['M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49',
    'M14.084 14.158a3 3 0 0 1-4.242-4.242',
    'M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143', 'm2 2 20 20'];
const ICON_PLUG = ['M12 22v-5', 'M9 8V2', 'M15 8V2', 'M18 8v5a4 4 0 0 1-4 4h-4a4 4 0 0 1-4-4V8Z'];

const Logo = () => (
    <span aria-hidden="true" className={styles.logoTile} style={{backgroundImage: `url(${LOGO_TILE})`}}>
        <svg height="16" viewBox="1236 25 264 217" width="20">
            <path d="M1236.95 25.67h99.82l82.29 107.92-82.29 107.92h-99.82l80.26-107.92-80.26-107.92z" fill="#ffffff" />
            <path
                d="M1430.5 148.07l-50.79 66.61 20.46 26.83H1500l-69.5-93.44zm0-28.96l69.5-93.44h-99.83l-20.46 26.84 50.79 66.6z"
                fill="#ffffff"
            />
        </svg>
    </span>
);

const Switch = ({checked, description, disabled, label, onChange}: {
    checked: boolean, description: string, disabled?: boolean, label: string, onChange: (boolean) => void,
}) => (
    <div className={styles.toggle}>
        <button
            aria-checked={checked}
            aria-label={label}
            className={styles.switch}
            disabled={disabled}
            onClick={() => onChange(!checked)}
            role="switch"
            type="button"
        >
            <span className={styles.knob} />
        </button>
        <div className={styles.toggleText}>
            <span>{label}</span>
            <span className={styles.help}>{description}</span>
        </div>
    </div>
);

const Card = ({action, children, sub, title, tool}: {
    action?: React$Node, children: React$Node, sub?: string, title: string, tool?: string,
}) => (
    <section className={styles.card}>
        <div className={styles.cardHead}>
            <div>
                <h2 className={styles.cardTitle}>
                    {title}
                    {tool && <code className={styles.toolName}>{tool}</code>}
                </h2>
                {sub && <p className={styles.cardSub}>{sub}</p>}
            </div>
            <div className={styles.actions}>{action}</div>
        </div>
        <div className={styles.cardBody}>{children}</div>
    </section>
);

const languageName = (locale: string): string => {
    try {
        // $FlowFixMe Intl.DisplayNames is not in Flow's lib yet
        return new Intl.DisplayNames(['en'], {type: 'language'}).of(locale.replace('_', '-')) || locale;
    } catch (e) {
        return locale;
    }
};

type Check = {detail: string, level: string, pages?: number, products?: number};

type Overview = {
    canSave: boolean,
    canSaveConsent: boolean,
    forms: ?Array<{id: number, mapping: {[string]: ?string}, title: string}>,
    templates: Array<{key: string, title: string}>,
    versions: {bundle: ?string, contract: string, sulu: ?string},
    webspaces: Array<{
        consent: {cookie: string, required: boolean, source: string},
        excludePaths: Array<string>,
        key: string,
        locales: Array<{default: boolean, locale: string, pages: ?number}>,
        name: string,
        pluginSecret?: boolean,
        saved: ?{updatedAt: string, updatedBy: ?string},
        shopKey: ?string,
        shopKeySource: ?string,
        widget: boolean,
    }>,
    tools: Array<string>,
    widget: {consentTool: boolean},
};

export default function XCommerceSettings() {
    const [data, setData] = useState<?Overview>(null);
    const [error, setError] = useState<?string>(null);

    const [secret, setSecret] = useState('');
    const [signingSecret, setSigningSecret] = useState('');
    const [showSecret, setShowSecret] = useState(false);
    const [editingSecret, setEditingSecret] = useState(false);
    const [webspaceKey, setWebspaceKey] = useState('');
    const [status, setStatus] = useState('idle');
    const [step, setStep] = useState(0);
    const [result, setResult] = useState<?{
        checkedAt: string,
        checks?: {[string]: Check},
        message: string,
        origin: ?string,
        signed?: Check,
        status: string,
    }>(null);

    const [templateMode, setTemplateMode] = useState('all');
    const [templates, setTemplates] = useState<Array<string>>([]);
    const [excludes, setExcludes] = useState('');

    const [formId, setFormId] = useState<?number>(null);
    const [requireConsent, setRequireConsent] = useState(true);
    const [honeypot, setHoneypot] = useState(true);

    const [showWidget, setShowWidget] = useState(true);
    const [afterConsent, setAfterConsent] = useState(false);
    const [consentCookie, setConsentCookie] = useState('');
    const [saveNote, setSaveNote] = useState<?{error: boolean, text: string}>(null);
    const [saving, setSaving] = useState(false);

    const timer = useRef(null);
    const request = useRef(0);
    const confirmTimer = useRef(null);
    const [confirmingDisconnect, setConfirmingDisconnect] = useState(false);

    const load = (keep: ?string) => Requester.get(OVERVIEW_URL)
        .then((overview: Overview) => {
            const first = overview.webspaces.find((item) => item.key === keep)
                || overview.webspaces.find((item) => item.widget) || overview.webspaces[0];
            setData(overview);
            setWebspaceKey(first ? first.key : '');
            setShowWidget(first ? first.widget : true);
            setExcludes(first ? first.excludePaths.join(', ') : '');
            setAfterConsent(first ? first.consent.required : false);
            setConsentCookie(first ? first.consent.cookie : '');

            return overview;
        });

    useEffect(() => {
        load(null)
            .then((overview: Overview) => {
                setFormId(overview.forms && overview.forms[0] ? overview.forms[0].id : null);
            })
            .catch((failure) => failureText(failure, 'Could not load the X-Commerce settings.').then(setError));

        return () => clearTimeout(timer.current);
    }, []);

    const webspace = useMemo(
        () => (data ? data.webspaces.find((item) => item.key === webspaceKey) : null),
        [data, webspaceKey]
    );
    const form = data && data.forms ? data.forms.find((item) => item.id === formId) : null;

    const runTest = (key: string = webspaceKey) => {
        clearTimeout(timer.current);
        const current = ++request.current;
        setStatus('testing');
        setResult(null);
        setStep(0);

        const pasted = secret.trim();
        const signing = signingSecret.trim();
        Requester.post(`${CONNECTION_URL}?webspace=${encodeURIComponent(key)}`, {
            ...(pasted ? {shopKey: pasted} : {}),
            ...(signing ? {pluginSecret: signing} : {}),
        })
            .catch((failure) => failureText(failure, 'The check could not be run.').then((message) => ({
                status: message === FORBIDDEN ? 'forbidden' : 'unreachable',
                message,
                origin: null,
                checkedAt: '',
            })))
            .then((answer) => {
                // A slower answer for an earlier test or another webspace is ignored.
                if (current !== request.current) {
                    return;
                }
                setResult(answer);
                if (answer.status !== 'connected') {
                    setStatus('failed');

                    return;
                }

                const site = answer.checks || {};
                const attention = [answer.signed, site.content, site.website]
                    .some((check) => check && check.level !== 'ok' && check.level !== 'skipped');
                const advance = (next: number) => {
                    timer.current = setTimeout(() => {
                        if (current !== request.current) {
                            return;
                        }
                        setStep(next + 1);
                        if (next + 1 >= CHECK_LABELS.length) {
                            setStatus(attention ? 'attention' : 'connected');

                            return;
                        }
                        advance(next + 1);
                    }, STEP_MS);
                };
                setStep(1);
                advance(1);
            });
    };

    // Opening the page or switching the webspace only shows the saved state; the test runs on the button,
    // because it also registers this site with X-Commerce.
    useEffect(() => {
        request.current += 1;
        clearTimeout(timer.current);
        clearTimeout(confirmTimer.current);
        setConfirmingDisconnect(false);
        setStatus('idle');
        setResult(null);
        setStep(0);
    }, [webspaceKey]);

    // Two clicks: the first one asks for confirmation on the button itself.
    const disconnect = () => {
        if (!confirmingDisconnect) {
            setConfirmingDisconnect(true);
            clearTimeout(confirmTimer.current);
            confirmTimer.current = setTimeout(() => setConfirmingDisconnect(false), 6000);

            return;
        }
        clearTimeout(confirmTimer.current);
        setConfirmingDisconnect(false);
        Requester.delete(`${CONNECTION_URL}?webspace=${encodeURIComponent(webspaceKey)}`)
            .then(() => {
                setSaveNote({error: false, text: 'Disconnected. The assistant no longer shows on this webspace.'});

                return load(webspaceKey);
            })
            .catch((failure) => failureText(failure, 'Could not disconnect. Please try again.')
                .then((text) => setSaveNote({error: true, text})));
    };

    const save = () => {
        setSaving(true);
        setSaveNote(null);
        const pasted = secret.trim();
        const signing = signingSecret.trim();
        Requester.put(`${SETTINGS_URL}?webspace=${encodeURIComponent(webspaceKey)}`, {
            ...(pasted ? {shopKey: pasted} : {}),
            ...(signing ? {pluginSecret: signing} : {}),
            widgetEnabled: showWidget,
            excludePaths: excludes,
            consentRequired: afterConsent,
            consentCookie: consentCookie.trim(),
        })
            .then((answer) => {
                setSecret('');
                setSigningSecret('');
                setShowSecret(false);
                const secretNote = answer && answer.pairing && answer.pairing.status === 'not_configured' && pasted
                    ? answer.pairing.message
                    : null;
                setSaveNote(answer && answer.consentSaved === false
                    ? {error: true, text: answer.message || 'Saved, except the cookie consent settings.'}
                    : secretNote
                        ? {error: true, text: secretNote}
                        : {error: false, text: pasted ? 'Saved. The site now uses this shop key.' : 'Saved.'});

                return load(webspaceKey);
            })
            .catch((failure) => failureText(failure, 'Not saved. Please try again.')
                .then((text) => setSaveNote({error: true, text})))
            .finally(() => setSaving(false));
    };

    if (error) {
        return <div className={styles.page}><p className={styles.loading}>{error}</p></div>;
    }

    if (!data || !webspace) {
        return <div className={styles.page}><p className={styles.loading}>Loading…</p></div>;
    }

    const locales = webspace.locales;
    const defaultLocale = locales.find((item) => item.default) || locales[0];
    const others = locales.filter((item) => item !== defaultLocale);
    const pageTotal = locales.reduce((sum, item) => sum + (item.pages || 0), 0);
    const host = result && result.origin ? result.origin.replace(/^https?:\/\//, '') : window.location.hostname;
    const storedShown = !editingSecret && !secret && !!webspace.shopKey;
    const secretValue = storedShown ? (showSecret ? webspace.shopKey || '' : '•'.repeat(40)) : secret;

    const keyLabel = secret.trim() ? 'Pasted shop key' : `Shop key ${webspace.shopKey || ''}`;

    const site = (result && result.checks) || {};
    const checkDetails = [
        `${keyLabel} · allowed domain ${host}`,
        result && result.signed ? result.signed.detail : 'Not run',
        site.content ? site.content.detail : 'Not run',
        site.website ? site.website.detail : 'Not run',
    ];

    const checks = CHECK_LABELS.map((label, i) => {
        if (status === 'failed') {
            return i === 0
                ? {...MARK.bad, label, detail: result ? result.message : 'Not run'}
                : {...MARK.idle, label, detail: 'Not run'};
        }
        if (i === 1 && i < step) {
            const signed = result ? result.signed : null;
            const mark = !signed || signed.level === 'skipped' ? 'skipped' : LEVEL_MARK[signed.level] || 'bad';

            return {...MARK[mark], label, detail: checkDetails[i]};
        }
        if (i < step && SITE_CHECKS[String(i)]) {
            const check = site[SITE_CHECKS[String(i)]];

            return {...MARK[check ? LEVEL_MARK[check.level] || 'bad' : 'idle'], label, detail: checkDetails[i]};
        }
        if (i < step) {
            return {...MARK.done, label, detail: checkDetails[i]};
        }

        return {...MARK.idle, label, detail: status === 'testing' && i === step ? 'Running…' : 'Not run', running: status === 'testing' && i === step};
    });

    const pill = STATUS[status];
    const signedProblem = result && result.signed && !['ok', 'skipped'].includes(result.signed.level)
        ? [CHECK_LABELS[1]]
        : [];
    const open = signedProblem.concat(Object.keys(SITE_CHECKS)
        .filter((i) => site[SITE_CHECKS[i]] && site[SITE_CHECKS[i]].level !== 'ok')
        .map((i) => CHECK_LABELS[Number(i)]));
    const ready = site.content ? site.content.pages || 0 : pageTotal;
    const products = site.content ? site.content.products || 0 : 0;

    return (
        <div className={styles.page}>
            <button className={styles.back} onClick={() => window.history.back()} type="button">
                <Icon paths={ICON_BACK} />Settings
            </button>

            <div className={styles.titleRow}>
                <Logo />
                <div className={styles.titleText}>
                    <h1 className={styles.title}>X-Commerce</h1>
                    <p className={styles.subtitle}>
                        Sulu bundle · version {data.versions.bundle || '—'} · by solution25
                    </p>
                </div>
                <div className={styles.actions}>
                    {saveNote &&
                        <span
                            className={styles.saveNote}
                            role="status"
                            style={saveNote.error ? {color: '#b42318'} : {color: '#1e7b4b'}}
                        >
                            {saveNote.text}
                        </span>
                    }
                    <button className={styles.primary} disabled={saving} onClick={save} type="button">
                        {saving ? 'Saving…' : 'Save'}
                    </button>
                </div>
            </div>

            <Card
                action={
                    <span className={styles.status} style={{background: pill.bg, color: pill.fg}}>
                        <span className={styles.statusDot} />{pill.label}
                    </span>
                }
                sub="Pair this website with your X-Commerce organisation"
                title="Connection"
            >
                <div className={styles.gridConnection}>
                    <div className={styles.field}>
                        <label className={styles.label} htmlFor="xc-secret">Shop key</label>
                        <div className={styles.row}>
                            <input
                                autoComplete="off"
                                className={`${styles.input} ${styles.mono}`}
                                id="xc-secret"
                                onBlur={() => setEditingSecret(false)}
                                onChange={(event) => setSecret(event.target.value)}
                                onFocus={() => setEditingSecret(true)}
                                placeholder={webspace.shopKey ? 'Paste a new shop key to replace the configured one' : 'xc_…'}
                                spellCheck={false}
                                type={showSecret || storedShown ? 'text' : 'password'}
                                value={secretValue}
                            />
                            <button className={styles.secondary} onClick={() => setShowSecret(!showSecret)} type="button">
                                <Icon paths={showSecret ? ICON_EYE_OFF : ICON_EYE} />{showSecret ? 'Hide' : 'Show'}
                            </button>
                        </div>
                        <p className={styles.help}>
                            From X-Commerce › Shops and connections › Connect a shop. Stored encrypted. It is part of
                            every page of the site, so it is not a password.
                        </p>
                    </div>
                    <div className={styles.field}>
                        <label className={styles.label} htmlFor="xc-webspace">Webspace</label>
                        <select
                            className={styles.select}
                            id="xc-webspace"
                            onChange={(event) => {
                                const next = data.webspaces.find((item) => item.key === event.target.value);
                                setWebspaceKey(event.target.value);
                                setStatus('idle');
                                setStep(0);
                                setResult(null);
                                setSecret('');
                                setSigningSecret('');
                                setSaveNote(null);
                                setShowWidget(next ? next.widget : true);
                                setExcludes(next ? next.excludePaths.join(', ') : '');
                                setAfterConsent(next ? next.consent.required : false);
                                setConsentCookie(next ? next.consent.cookie : '');
                            }}
                            value={webspaceKey}
                        >
                            {data.webspaces.map((item) => (
                                <option key={item.key} value={item.key}>
                                    {item.key} ({item.locales.map((locale) => locale.locale).join(', ')})
                                </option>
                            ))}
                        </select>
                        <p className={styles.help}>One connection per webspace.</p>
                    </div>
                    <div className={styles.field}>
                        <label className={styles.label} htmlFor="xc-signing">Signing secret</label>
                        <div className={styles.row}>
                            <input
                                autoComplete="off"
                                className={`${styles.input} ${styles.mono}`}
                                id="xc-signing"
                                onChange={(event) => setSigningSecret(event.target.value)}
                                placeholder={webspace.pluginSecret ? 'Saved · paste a new one to replace it' : 'Paste the signing secret'}
                                spellCheck={false}
                                type="password"
                                value={signingSecret}
                            />
                        </div>
                        <p className={styles.help}>
                            From X-Commerce › Shops and connections › your shop › Shop key. X-Commerce signs its calls to this site with it. Stored encrypted.
                        </p>
                    </div>
                </div>

                <div className={styles.pairRow}>
                    <button className={styles.primary} disabled={status === 'testing'} onClick={() => runTest()} type="button">
                        <Icon color="#ffffff" paths={ICON_PLUG} />Test connection
                    </button>
                    {webspace.shopKey &&
                        <button
                            className={styles.secondary}
                            disabled={status === 'testing'}
                            onClick={disconnect}
                            title="Remove the shop key and signing secret of this webspace."
                            type="button"
                        >
                            {confirmingDisconnect ? 'Click again to disconnect' : 'Disconnect'}
                        </button>
                    }
                    <span className={styles.pairNote}>
                        Checks the shop key, registers this site with X-Commerce and checks the content and website.
                    </span>
                </div>

                {status !== 'idle' &&
                    <>
                        <ol aria-label="Test steps" className={styles.checks}>
                            {checks.map((check) => (
                                <li className={styles.check} key={check.label}>
                                    <span
                                        aria-hidden="true"
                                        className={styles.checkMark}
                                        style={{background: check.bg, color: check.fg}}
                                    >
                                        {check.running ? <span className={styles.spin} /> : check.mark}
                                    </span>
                                    <div className={styles.checkText}>
                                        <span>{check.label}</span>
                                        <span className={styles.checkDetail}>{check.detail}</span>
                                    </div>
                                </li>
                            ))}
                        </ol>
                        {status !== 'testing' &&
                            <div
                                className={styles.result}
                                role="status"
                                style={status === 'failed'
                                    ? {background: '#fef3f2', color: '#b42318'}
                                    : status === 'attention'
                                        ? {background: '#fffaeb', color: '#b54708'}
                                        : {background: '#e6f4ec', color: '#1e7b4b'}}
                            >
                                <strong>{status === 'failed' ? 'Not connected' : pill.label}</strong>
                                <span>
                                    {status !== 'failed'
                                        ? `X-Commerce accepted the shop key and this domain · ${ready} ${ready === 1 ? 'page' : 'pages'}`
                                            + `${products ? ` (${products} ${products === 1 ? 'product' : 'products'})` : ''} ready for the assistant`
                                            + `${open.length ? ` · Needs attention: ${open.join(', ')}` : ''}`
                                            + `${secret.trim() ? ' · Click Save to use this key' : ''}`
                                        : result && result.status === 'forbidden'
                                            ? FORBIDDEN
                                            : result && result.status === 'unreachable'
                                                ? 'X-Commerce could not be reached. Try again in a moment.'
                                                : 'Check the shop key and try again.'}
                                </span>
                            </div>
                        }
                    </>
                }
            </Card>

            <Card sub="What the assistant may read from your pages" title="Website content" tool="content_read">
                <div className={styles.grid2}>
                    <div className={styles.field}>
                        <span className={styles.label}>Workspace</span>
                        <div className={styles.readonly}>Live (published pages only)</div>
                        <p className={styles.help}>Drafts are never read.</p>
                    </div>
                    <div className={styles.field}>
                        <span className={styles.label}>Languages</span>
                        <div className={styles.pills}>
                            {locales.map((item) => (
                                <span className={styles.pill} key={item.locale}>
                                    {item.locale}{item.default ? ' · default' : ''}
                                </span>
                            ))}
                        </div>
                        <p className={styles.help}>
                            {others.length
                                ? `If a page has no ${others.map((item) => languageName(item.locale)).join(' or ')} version, `
                                    + `the ${languageName(defaultLocale.locale)} one is used.`
                                : 'This webspace has one language.'}
                        </p>
                    </div>
                    <div className={styles.field}>
                        <label className={styles.label} htmlFor="xc-templates">Page templates</label>
                        <select
                            className={styles.select}
                            id="xc-templates"
                            onChange={(event) => setTemplateMode(event.target.value)}
                            value={templateMode}
                        >
                            <option value="all">All templates ({data.templates.length})</option>
                            <option value="custom">
                                {templateMode === 'custom' && templates.length
                                    ? data.templates.filter((item) => templates.includes(item.key))
                                        .map((item) => item.title).join(', ')
                                    : 'Custom selection…'}
                            </option>
                        </select>
                        {templateMode === 'custom' &&
                            <div className={styles.pills}>
                                {data.templates.map((item) => {
                                    const on = templates.includes(item.key);

                                    return (
                                        <button
                                            aria-pressed={on}
                                            className={`${styles.pill} ${on ? styles.pillOn : ''}`}
                                            key={item.key}
                                            onClick={() => setTemplates(
                                                on ? templates.filter((key) => key !== item.key) : [...templates, item.key]
                                            )}
                                            type="button"
                                        >
                                            {item.title}
                                        </button>
                                    );
                                })}
                            </div>
                        }
                    </div>
                    <div className={styles.field}>
                        <label className={styles.label} htmlFor="xc-excludes">Exclude paths</label>
                        <input
                            className={`${styles.input} ${styles.mono}`}
                            id="xc-excludes"
                            onChange={(event) => setExcludes(event.target.value)}
                            placeholder="/intern/*, /jobs/archiv/*"
                            spellCheck={false}
                            type="text"
                            value={excludes}
                        />
                        <p className={styles.help}>Comma-separated. Excluded pages are never sent to X-Commerce.</p>
                    </div>
                </div>
            </Card>

            <Card
                sub="Lets the assistant send a lead through your contact form"
                title="Contact form"
                tool="contact_form_submit"
            >
                <div className={styles.grid2}>
                    <div className={styles.field}>
                        <label className={styles.label} htmlFor="xc-form">Form</label>
                        {data.forms
                            ? (
                                <select
                                    className={styles.select}
                                    disabled={!data.forms.length}
                                    id="xc-form"
                                    onChange={(event) => setFormId(Number(event.target.value))}
                                    value={formId ?? ''}
                                >
                                    {data.forms.length
                                        ? data.forms.map((item) => (
                                            <option key={item.id} value={item.id}>
                                                {item.title} (FormBundle · id {item.id})
                                            </option>
                                        ))
                                        : <option value="">No forms yet. Create one under Forms.</option>}
                                </select>
                            )
                            : (
                                <select className={styles.select} disabled id="xc-form">
                                    <option>SuluFormBundle is not installed</option>
                                </select>
                            )}
                        <p className={styles.help}>Submissions go through the normal FormBundle handling and e-mails.</p>
                    </div>
                    <div className={styles.field}>
                        <span className={styles.label}>Field mapping</span>
                        <div className={styles.mapping}>
                            {['name', 'email', 'message', 'consent'].map((key) => {
                                const target = form ? form.mapping[key] : null;

                                return (
                                    <span key={key}>
                                        {key} → {target
                                            ? <code className={styles.mono}>{target}</code>
                                            : <span className={styles.missing}>no matching field</span>}
                                        {key === 'consent' && requireConsent ? ' (required)' : ''}
                                    </span>
                                );
                            })}
                        </div>
                    </div>
                </div>
                <Switch
                    checked={requireConsent}
                    description="The assistant asks the visitor to agree before sending."
                    label="Require the privacy consent checkbox"
                    onChange={setRequireConsent}
                />
                <Switch
                    checked={honeypot}
                    description="Submissions from the assistant pass the same checks as the website form."
                    label="Spam protection (honeypot)"
                    onChange={setHoneypot}
                />
            </Card>

            <Card title="Website widget">
                <Switch
                    checked={showWidget}
                    description="Uses the connection’s public site key."
                    label="Show the assistant on this webspace"
                    onChange={setShowWidget}
                />
                <Switch
                    checked={afterConsent}
                    description={'The assistant starts once the consent cookie is set, or when your consent tool '
                        + 'dispatches the x-commerce:consent event. Nothing is shown, stored or sent before.'
                        + (data.widget.consentTool ? ' consentmanager.net is configured as well.' : '')}
                    disabled={!showWidget || !data.canSaveConsent}
                    label="Load only after cookie consent"
                    onChange={setAfterConsent}
                />
                {afterConsent &&
                    <div className={styles.grid2}>
                        <div className={styles.field}>
                            <label className={styles.label} htmlFor="xc-consent-cookie">Consent cookie</label>
                            <input
                                className={`${styles.input} ${styles.mono}`}
                                disabled={!showWidget || !data.canSaveConsent}
                                id="xc-consent-cookie"
                                onChange={(event) => setConsentCookie(event.target.value)}
                                placeholder="x-commerce-chat"
                                spellCheck={false}
                                type="text"
                                value={consentCookie}
                            />
                            <p className={styles.help}>
                                Set by your cookie banner when the visitor allows the chat (any value except empty or 0).
                            </p>
                        </div>
                    </div>
                }
                {!data.canSaveConsent &&
                    <p className={styles.help}>
                        Run bin/console doctrine:migrations:migrate once to save the cookie consent settings here.
                    </p>
                }
            </Card>

            <div className={styles.footer}>
                <span>Bundle {data.versions.bundle || '—'}</span>
                <span>Sulu {data.versions.sulu || '—'}</span>
                <span>Contract {data.versions.contract}</span>
                <span>Connection {status === 'connected' ? (secret.trim() ? 'pasted key' : webspace.shopKey || '—') : '—'}</span>
                <span>Last heartbeat {status === 'connected' && result && result.checkedAt ? new Date(result.checkedAt).toLocaleTimeString() : '—'}</span>
                <span className={styles.preview} style={{color: '#737373'}}>
                    {webspace.saved
                        ? `Saved ${new Date(webspace.saved.updatedAt.replace(' ', 'T')).toLocaleString()}${webspace.saved.updatedBy ? ` by ${webspace.saved.updatedBy}` : ''}`
                        : 'Not saved yet · values from the configuration'}
                </span>
            </div>
        </div>
    );
}
