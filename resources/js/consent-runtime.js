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

    // Names that optional scripts leave under this site's own address, by category.
    const traces =
        config.clear && typeof config.clear === 'object' ? config.clear : {}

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

    // A script that ran before the refusal can write again until its page is left, so every page looks once more.
    const clearTraces = () => {
        const patterns = Object.keys(traces)
            .filter((category) => allows(category) === false)
            .flatMap((category) => traces[category])
        if (patterns.length === 0) return
        const isTrace = (name) =>
            patterns.some((pattern) =>
                pattern.endsWith('*')
                    ? name.startsWith(pattern.slice(0, -1))
                    : name === pattern,
            )
        // A script may have set its cookie for this host or for any domain above it.
        const labels = (location.hostname || '').split('.')
        const domains = labels
            .slice(0, -1)
            .map((_, index) => `; Domain=${labels.slice(index).join('.')}`)
        document.cookie
            .split('; ')
            .map((part) => part.split('=')[0])
            .filter(isTrace)
            .forEach((name) =>
                ['', ...domains].forEach((domain) => {
                    document.cookie = `${name}=; Path=/; Max-Age=0${domain}`
                }),
            )
        for (const kind of ['localStorage', 'sessionStorage']) {
            try {
                const storage = window[kind]
                Object.keys(storage)
                    .filter(isTrace)
                    .forEach((name) => storage.removeItem(name))
            } catch {
                // The browser keeps storage from this page, so nothing was stored either.
            }
        }
    }

    // A frame that was loaded with consent is emptied when the consent is taken back.
    const unloadFrames = () => {
        document
            .querySelectorAll('iframe[data-capell-consent][src]')
            .forEach((frame) => {
                if (
                    frame.dataset.src ||
                    allows(frame.dataset.capellConsent) !== false
                )
                    return
                frame.dataset.src = frame.src
                frame.src = 'about:blank'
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
        clearTraces()
        unloadFrames()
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
    clearTraces()

    window.CapellPrivacy = Object.freeze({
        allows,
        consent,
        choose,
        open: showBanner,
    })

    const settings = () =>
        document.querySelector('[data-privacy-consent-settings]')
    const dialog = () => document.querySelector('[data-privacy-consent-dialog]')

    const preferencesPath = (() => {
        try {
            return new URL(config.preferencesUrl, document.baseURI).pathname
        } catch {
            return null
        }
    })()

    // A link to the choices, whether this package drew it or the site placed its own.
    const isSettingsLink = (link) => {
        if (link.hasAttribute('data-privacy-consent-open')) return true
        try {
            const url = new URL(link.href, document.baseURI)
            return (
                url.origin === location.origin &&
                url.pathname === preferencesPath
            )
        } catch {
            return false
        }
    }

    // Into the row of legal links when the theme marks one, else to the end of the site's footer, else where it is.
    const placeSettings = () => {
        const element = settings()
        if (!element) return
        const isOwn = (link) =>
            !element.contains(link) &&
            !banner()?.contains(link) &&
            isSettingsLink(link)
        element.hidden =
            location.pathname === preferencesPath ||
            [...document.querySelectorAll('a[href]')].some(isOwn)
        const place = document.querySelector('[data-privacy-consent-place]')
        const footer = [...document.querySelectorAll('footer')]
            .filter((candidate) => !candidate.closest('article, dialog'))
            .pop()
        const target = place ?? footer
        if (!target || target.contains(element)) return
        element.toggleAttribute('data-placed', Boolean(place))
        target.append(element)
    }

    let opener = null

    const openSettings = (link) => {
        const element = dialog()
        if (typeof element?.showModal !== 'function') return false
        element.querySelectorAll('input[type="checkbox"]').forEach((box) => {
            const refused = refusedBySignal(box.value)
            box.checked = allows(box.value) === true
            box.disabled = box.value === 'essential' || refused
        })
        element.querySelector('[data-privacy-consent-signal]').hidden =
            !categories.some(refusedBySignal)
        element.querySelector('[data-privacy-consent-error]').hidden = true
        element.querySelector('[data-privacy-consent-form]').hidden = false
        element.querySelector('[data-privacy-consent-withdrawn]').hidden = true
        opener = link
        element.showModal()
        return true
    }

    const saveSettings = async (form, answer) => {
        const element = dialog()
        const before = categories.filter((name) => allows(name) === true)
        const saved = await choose(
            [...form.querySelectorAll('input')]
                .filter((box) =>
                    answer === 'all'
                        ? !refusedBySignal(box.value)
                        : answer !== 'none' && box.checked,
                )
                .map((box) => box.value),
        )
        form.querySelector('[data-privacy-consent-error]').hidden = saved
        if (!saved) return
        if (before.every((name) => allows(name) === true)) {
            element.close()
            return
        }
        // Consent was taken back: say what that did, and what no website can do.
        const result = element.querySelector('[data-privacy-consent-withdrawn]')
        form.hidden = true
        result.hidden = false
        result.focus()
    }

    // On the document, so the link and the choices keep working when navigation swaps the page underneath.
    const listenForSettings = () => {
        document.addEventListener('click', (event) => {
            if (!(event.target instanceof Element)) return
            if (event.target.closest('[data-privacy-consent-close]')) {
                dialog()?.close()
                return
            }
            const link = event.target.closest('a[href]')
            if (
                !link ||
                event.defaultPrevented ||
                event.button !== 0 ||
                event.metaKey ||
                event.ctrlKey ||
                event.shiftKey ||
                event.altKey ||
                location.pathname === preferencesPath ||
                !isSettingsLink(link)
            )
                return
            if (openSettings(link)) event.preventDefault()
        })
        document.addEventListener('submit', (event) => {
            if (!event.target.matches?.('[data-privacy-consent-form]')) return
            event.preventDefault()
            saveSettings(event.target, event.submitter?.value)
        })
        // The bar's own link is gone once the choice is made, so the lasting one takes the focus then.
        document.addEventListener(
            'close',
            (event) => {
                if (event.target !== dialog()) return
                const link = opener?.closest('[hidden]')
                    ? settings()?.querySelector('a')
                    : opener
                opener = null
                link?.focus()
            },
            true,
        )
    }

    const boundBanners = new WeakSet()

    const start = () => {
        syncBanner()
        placeSettings()
        activate()
        const element = banner()
        if (!element || boundBanners.has(element)) return
        boundBanners.add(element)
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

    listenForSettings()
    document.addEventListener('livewire:navigated', start)
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start, { once: true })
    } else {
        start()
    }
    document.addEventListener('capell:content-ready', (event) =>
        activate(event.target instanceof Element ? event.target : document),
    )
})()
