// Privacy Centre consent runtime. Loaded from the page head as a same-origin script, never
// inline, so cached pages carry no per-request CSP nonce and it is defined before any script
// or embed asks for consent. It reads only the visitor's own consent cookie,
// so it works on cached pages. It follows Core's window.CapellPrivacy contract: a Global
// Privacy Control or Do Not Track signal refuses the opt-out categories (analytics and
// marketing by default), and a category nobody has chosen is undecided.
;(() => {
    if (window.CapellPrivacy) return

    const configElement = document.getElementById(
        'capell-privacy-consent-config',
    )
    let config = {}
    try {
        config = JSON.parse(configElement?.textContent || '{}')
    } catch {
        config = {}
    }

    const categories = Array.isArray(config.categories) ? config.categories : []
    const purposes =
        config.purposes && typeof config.purposes === 'object'
            ? config.purposes
            : {}
    const version = typeof config.version === 'string' ? config.version : ''
    const cookieName = config.cookie || 'capell_privacy_consent'
    const optOutCategories = Array.isArray(config.optOutCategories)
        ? config.optOutCategories.filter(
              (category) => typeof category === 'string',
          )
        : ['analytics', 'marketing']
    const optedOut =
        navigator.globalPrivacyControl === true ||
        navigator.doNotTrack === '1' ||
        window.doNotTrack === '1'
    const refusedBySignal = (category) =>
        optedOut &&
        category !== 'essential' &&
        optOutCategories.includes(category)
    const signalPrefix =
        typeof config.signalPrefix === 'string' && config.signalPrefix
            ? config.signalPrefix
            : 'capell_consent_'
    const signalMaxAge =
        Number.isInteger(config.signalMaxAge) && config.signalMaxAge > 0
            ? config.signalMaxAge
            : 60 * 60 * 24 * 180
    // Signals are host-only; a domain-wide copy for the session domain is removed as well.
    const signalDomain =
        typeof config.signalDomain === 'string' &&
        /^\.?[a-z0-9.-]+$/i.test(config.signalDomain)
            ? config.signalDomain
            : null

    const readCookie = (name) => {
        const prefix = `${name}=`
        const entry = document.cookie
            .split('; ')
            .find((part) => part.startsWith(prefix))
        if (!entry) return null
        try {
            return decodeURIComponent(
                entry.slice(prefix.length).replace(/\+/g, ' '),
            )
        } catch {
            return null
        }
    }

    // The saved choice, or null when the visitor has not chosen under the current policy version.
    const consent = () => {
        const raw = readCookie(cookieName)
        if (!raw) return null
        try {
            const value = JSON.parse(raw)
            if (
                !value ||
                typeof value.id !== 'string' ||
                (value.v || '') !== version
            )
                return null
            return {
                id: value.id,
                version,
                granted: Array.isArray(value.c)
                    ? value.c.filter((category) =>
                          categories.includes(category),
                      )
                    : [],
            }
        } catch {
            return null
        }
    }

    // true: granted. false: refused, by the visitor or an opt-out signal. null: not decided yet.
    const allows = (name) => {
        if (typeof name !== 'string') return null
        const category = categories.includes(name)
            ? name
            : Object.prototype.hasOwnProperty.call(purposes, name)
              ? purposes[name]
              : null
        if (typeof category !== 'string' || !categories.includes(category))
            return null
        if (category === 'essential') return true
        if (refusedBySignal(category)) return false
        const current = consent()
        if (!current) return null
        return current.granted.includes(category)
    }

    // Scripts and frames marked with data-capell-consent load only once their category is granted.
    const activate = (root = document) => {
        root.querySelectorAll(
            'script[type="text/plain"][data-capell-consent]',
        ).forEach((placeholder) => {
            if (allows(placeholder.dataset.capellConsent) !== true) return
            const script = document.createElement('script')
            for (const attribute of placeholder.attributes) {
                if (
                    attribute.name === 'type' ||
                    attribute.name === 'data-capell-consent' ||
                    attribute.name === 'data-type'
                )
                    continue
                script.setAttribute(attribute.name, attribute.value)
            }
            if (placeholder.nonce) script.nonce = placeholder.nonce
            if (placeholder.dataset.type) script.type = placeholder.dataset.type
            script.text = placeholder.text
            placeholder.replaceWith(script)
        })
        root.querySelectorAll('iframe[data-capell-consent][data-src]').forEach(
            (frame) => {
                if (allows(frame.dataset.capellConsent) !== true) return
                if (!isWebAddress(frame.dataset.src)) return
                frame.src = frame.dataset.src
                frame.removeAttribute('data-src')
            },
        )
    }

    // Frames load only http and https addresses, never javascript: or data: URLs.
    const isWebAddress = (value) => {
        try {
            const { protocol } = new URL(value, document.baseURI)
            return protocol === 'https:' || protocol === 'http:'
        } catch {
            return false
        }
    }

    // One plain cookie per granted optional category for other packages, such as Experiments, to
    // read. Kept in step on every page, so an outdated or refused choice withdraws them.
    const syncSignals = () => {
        const secure = location.protocol === 'https:' ? '; Secure' : ''
        categories.forEach((category) => {
            if (category === 'essential') return
            const name = `${signalPrefix}${category}`
            if (allows(category) === true) {
                document.cookie = `${name}=granted; Path=/; Max-Age=${signalMaxAge}; SameSite=Lax${secure}`
            } else if (readCookie(name) !== null) {
                document.cookie = `${name}=; Path=/; Max-Age=0; SameSite=Lax${secure}`
                if (signalDomain)
                    document.cookie = `${name}=; Path=/; Domain=${signalDomain}; Max-Age=0; SameSite=Lax${secure}`
            }
        })
    }

    const banner = () => document.querySelector('[data-privacy-consent-banner]')

    const showBanner = () => {
        const element = banner()
        if (element) element.hidden = false
    }

    const syncBanner = () => {
        const element = banner()
        if (element) element.hidden = consent() !== null
    }

    const csrfToken = async () => {
        let token = readCookie('XSRF-TOKEN')
        if (!token && config.preferencesUrl) {
            await fetch(config.preferencesUrl, {
                credentials: 'same-origin',
                headers: { Accept: 'text/html' },
            })
            token = readCookie('XSRF-TOKEN')
        }
        return token
    }

    // Resolves true once the choice is saved, or false when it was not; it never rejects.
    const choose = async (granted) => {
        if (!config.endpoint || !Array.isArray(granted)) return false
        let response
        try {
            const token = await csrfToken()
            response = await fetch(config.endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    ...(token ? { 'X-XSRF-TOKEN': token } : {}),
                },
                body: JSON.stringify({
                    categories: granted.filter(
                        (category) =>
                            categories.includes(category) &&
                            category !== 'essential' &&
                            !refusedBySignal(category),
                    ),
                    surface: 'banner',
                    ...(typeof config.site === 'string'
                        ? { site: config.site }
                        : {}),
                }),
            })
        } catch {
            return false
        }
        if (!response.ok) return false
        syncSignals()
        syncBanner()
        activate()
        document.dispatchEvent(
            new CustomEvent('capell:privacy-consent-changed', {
                detail: consent(),
            }),
        )
        return true
    }

    // At once, from the page head, so scripts later in the page read signals that match the
    // current choice.
    syncSignals()

    window.CapellPrivacy = Object.freeze({
        allows,
        consent,
        choose,
        open: showBanner,
    })

    const start = () => {
        syncBanner()
        activate()
        const element = banner()
        // A choice that did not save leaves the banner open and says so, rather than doing nothing.
        const choseFromBanner = async (granted) => {
            const saved = await choose(granted)
            const error = element?.querySelector('[data-privacy-consent-error]')
            if (error) error.hidden = saved
        }
        element
            ?.querySelector('[data-privacy-consent-accept]')
            ?.addEventListener('click', () =>
                choseFromBanner(
                    categories.filter(
                        (category) =>
                            category !== 'essential' &&
                            !refusedBySignal(category),
                    ),
                ),
            )
        element
            ?.querySelector('[data-privacy-consent-reject]')
            ?.addEventListener('click', () => choseFromBanner([]))
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true })
    } else {
        start()
    }
    document.addEventListener('capell:content-ready', (event) =>
        activate(event.target instanceof Element ? event.target : document),
    )
})()
