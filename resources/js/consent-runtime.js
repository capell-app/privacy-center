// Privacy Centre consent runtime. Loaded from the page head as a same-origin script, never
// inline, so cached pages carry no per-request CSP nonce and it is defined before any script
// or embed asks for consent. It reads only the visitor's own consent cookie,
// so it works on cached pages.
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
    const globalPrivacyControl = navigator.globalPrivacyControl === true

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

    // true: granted. false: refused (or Global Privacy Control for marketing). null: not decided yet.
    const allows = (name) => {
        const category = categories.includes(name) ? name : purposes[name]
        if (typeof category !== 'string' || !categories.includes(category))
            return null
        if (category === 'essential') return true
        if (category === 'marketing' && globalPrivacyControl) return false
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
                    attribute.name === 'data-capell-consent'
                )
                    continue
                script.setAttribute(attribute.name, attribute.value)
            }
            if (placeholder.dataset.type) script.type = placeholder.dataset.type
            script.removeAttribute('data-type')
            script.text = placeholder.text
            placeholder.replaceWith(script)
        })
        root.querySelectorAll('iframe[data-capell-consent][data-src]').forEach(
            (frame) => {
                if (allows(frame.dataset.capellConsent) !== true) return
                frame.src = frame.dataset.src
                frame.removeAttribute('data-src')
            },
        )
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

    const choose = async (granted) => {
        if (!config.endpoint) return false
        const token = await csrfToken()
        const response = await fetch(config.endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                ...(token ? { 'X-XSRF-TOKEN': token } : {}),
            },
            body: JSON.stringify({ categories: granted, surface: 'banner' }),
        })
        if (!response.ok) return false
        syncBanner()
        activate()
        document.dispatchEvent(
            new CustomEvent('capell:privacy-consent-changed', {
                detail: consent(),
            }),
        )
        return true
    }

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
        element
            ?.querySelector('[data-privacy-consent-accept]')
            ?.addEventListener('click', () =>
                choose(
                    categories.filter(
                        (category) =>
                            category !== 'essential' &&
                            !(category === 'marketing' && globalPrivacyControl),
                    ),
                ),
            )
        element
            ?.querySelector('[data-privacy-consent-reject]')
            ?.addEventListener('click', () => choose([]))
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
