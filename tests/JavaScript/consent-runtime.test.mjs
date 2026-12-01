import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'
import vm from 'node:vm'

const source = readFileSync(
    new URL('../../resources/js/consent-runtime.js', import.meta.url),
    'utf8',
)

const siteConfig = {
    version: 'v1',
    cookie: 'capell_privacy_consent',
    categories: [
        'essential',
        'analytics',
        'marketing',
        'preferences',
        'functional',
    ],
    purposes: { youtube: 'marketing', openstreetmap: 'functional' },
    optOutCategories: ['analytics', 'marketing'],
    endpoint: '/privacy/consent',
    preferencesUrl: '/privacy/consent',
}

function frame(attributes) {
    const element = {
        attributes: new Map(Object.entries(attributes)),
        src: '',
        get dataset() {
            return {
                capellConsent: this.attributes.get('data-capell-consent'),
                src: this.attributes.get('data-src'),
            }
        },
        removeAttribute(name) {
            this.attributes.delete(name)
        },
    }
    return element
}

// Runs the runtime against a minimal page and returns its window.CapellPrivacy.
function runtime({
    config = siteConfig,
    granted = null,
    navigator = {},
    frames = [],
    fetch = async () => ({ ok: true }),
    banner = null,
} = {}) {
    const cookies = new Map()
    if (granted !== null) {
        cookies.set(
            'capell_privacy_consent',
            encodeURIComponent(
                JSON.stringify({
                    id: '8f0b8d5e-4c3a-4f0e-9c1d-1a2b3c4d5e6f',
                    v: 'v1',
                    c: granted,
                }),
            ),
        )
    }
    const requests = []
    const events = []
    const document = {
        readyState: 'complete',
        baseURI: 'https://example.test/',
        get cookie() {
            return [...cookies]
                .map(([name, value]) => `${name}=${value}`)
                .join('; ')
        },
        set cookie(value) {
            const [pair] = value.split('; ')
            const [name, ...rest] = pair.split('=')
            if (/Max-Age=0/.test(value)) cookies.delete(name)
            else cookies.set(name, rest.join('='))
        },
        getElementById: (id) =>
            id === 'capell-privacy-consent-config'
                ? { textContent: JSON.stringify(config) }
                : null,
        querySelector: (selector) =>
            banner && selector === '[data-privacy-consent-banner]'
                ? banner
                : null,
        querySelectorAll: (selector) =>
            selector.startsWith('iframe') ? frames : [],
        addEventListener: () => {},
        dispatchEvent: (event) => events.push(event),
    }
    const window = {}
    const context = {
        window,
        document,
        navigator,
        location: { protocol: 'https:' },
        URL,
        CustomEvent: class {
            constructor(type, init) {
                this.type = type
                this.detail = init?.detail
            }
        },
        fetch: async (url, init) => {
            if (init?.method === 'POST')
                requests.push({ url, body: JSON.parse(init.body) })
            return fetch(url, init)
        },
    }
    vm.runInNewContext(source, context)
    return { privacy: window.CapellPrivacy, requests, events, cookies }
}

test('a saved choice grants its categories and purposes and refuses the rest', () => {
    const { privacy } = runtime({ granted: ['analytics', 'functional'] })

    assert.equal(privacy.allows('essential'), true)
    assert.equal(privacy.allows('analytics'), true)
    assert.equal(privacy.allows('openstreetmap'), true)
    assert.equal(privacy.allows('marketing'), false)
    assert.equal(privacy.allows('youtube'), false)
    assert.equal(privacy.allows('unknown'), null)
    assert.equal(privacy.allows('toString'), null)
})

test('nobody has decided before the visitor chooses', () => {
    const { privacy } = runtime()

    assert.equal(privacy.allows('analytics'), null)
    assert.equal(privacy.consent(), null)
})

for (const [signal, navigator] of [
    ['Global Privacy Control', { globalPrivacyControl: true }],
    ['Do Not Track', { doNotTrack: '1' }],
]) {
    test(`${signal} refuses analytics and marketing whatever the choice`, () => {
        const { privacy } = runtime({
            granted: ['analytics', 'marketing', 'functional'],
            navigator,
        })

        assert.equal(privacy.allows('analytics'), false)
        assert.equal(privacy.allows('marketing'), false)
        assert.equal(privacy.allows('youtube'), false)
        assert.equal(privacy.allows('functional'), true)
        assert.equal(runtime({ navigator }).privacy.allows('analytics'), false)
    })

    test(`${signal} keeps refused categories out of a saved choice`, async () => {
        const { privacy, requests, events } = runtime({ navigator })

        assert.equal(
            await privacy.choose(['analytics', 'marketing', 'functional']),
            true,
        )
        assert.deepEqual(requests[0].body.categories, ['functional'])
        assert.equal(events[0].type, 'capell:privacy-consent-changed')
    })
}

test('the opt-out categories follow the site configuration', () => {
    const { privacy } = runtime({
        config: { ...siteConfig, optOutCategories: ['marketing'] },
        granted: ['analytics'],
        navigator: { globalPrivacyControl: true },
    })

    assert.equal(privacy.allows('analytics'), true)
    assert.equal(privacy.allows('marketing'), false)
})

test('choose resolves false instead of rejecting when it cannot save', async () => {
    const offline = runtime({
        fetch: async () => {
            throw new Error('offline')
        },
    })

    assert.equal(await offline.privacy.choose(['analytics']), false)
    assert.equal(await offline.privacy.choose('analytics'), false)
    assert.equal(offline.events.length, 0)
})

test('a granted frame loads only an http or https address', () => {
    const web = frame({
        'data-capell-consent': 'openstreetmap',
        'data-src': 'https://www.openstreetmap.org/export/embed.html',
    })
    const script = frame({
        'data-capell-consent': 'openstreetmap',
        'data-src': 'javascript:alert(1)',
    })
    runtime({ granted: ['functional'], frames: [web, script] })

    assert.equal(web.src, 'https://www.openstreetmap.org/export/embed.html')
    assert.equal(script.src, '')
})

// A banner stub whose buttons and error line record what the runtime does to them.
function bannerStub() {
    const listeners = {}
    const error = { hidden: true }
    const hooks = {
        '[data-privacy-consent-accept]': 'accept',
        '[data-privacy-consent-reject]': 'reject',
    }
    return {
        hidden: false,
        error,
        click: (name) => listeners[name](),
        querySelector: (selector) =>
            selector === '[data-privacy-consent-error]'
                ? error
                : hooks[selector]
                  ? {
                        addEventListener: (_, handler) =>
                            (listeners[hooks[selector]] = handler),
                    }
                  : null,
    }
}

test('the banner says so and stays open when the choice cannot be saved', async () => {
    const banner = bannerStub()
    runtime({
        banner,
        fetch: async () => {
            throw new Error('offline')
        },
    })

    await banner.click('accept')

    assert.equal(banner.error.hidden, false)
    assert.equal(banner.hidden, false)
})

test('the banner hides its error again once a retry saves', async () => {
    const banner = bannerStub()
    let online = false
    runtime({
        banner,
        fetch: async () => {
            if (!online) throw new Error('offline')
            return { ok: true }
        },
    })

    await banner.click('reject')
    online = true
    await banner.click('reject')

    assert.equal(banner.error.hidden, true)
})

test('a saved choice names the site whose page rendered the runtime', async () => {
    // Bug caught: the banner posted no site, so a choice on a site mounted under a path was recorded for the host's
    // root site and never reached the mounted site's server-side sends.
    const { privacy, requests } = runtime({
        config: { ...siteConfig, site: '0123456789abcdef0123456789abcdef' },
    })

    assert.equal(await privacy.choose(['analytics']), true)
    assert.equal(requests[0].body.site, '0123456789abcdef0123456789abcdef')
})
