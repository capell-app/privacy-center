import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'
import { JSDOM } from 'jsdom'

// Outcome: a visitor can find, open and change the cookie choices on every page. The script is read to run it in a page.
const source = readFileSync(
    new URL('../../resources/js/consent-runtime.js', import.meta.url),
    'utf8',
)

const config = {
    version: 'v1',
    cookie: 'capell_privacy_consent',
    categories: ['essential', 'analytics', 'marketing', 'functional'],
    purposes: {},
    optOutCategories: ['analytics', 'marketing'],
    endpoint: '/privacy/consent',
    preferencesUrl: '/privacy/consent?site=abc',
    clear: { analytics: ['_ga', '_ga_*'], marketing: ['_fbp'] },
}

const choice = (granted) =>
    `capell_privacy_consent=${encodeURIComponent(JSON.stringify({ id: 'visitor', v: 'v1', c: granted }))}; path=/`

const settings = `
    <div data-privacy-consent-settings><a href="/privacy/consent?site=abc" data-privacy-consent-open>Cookie settings</a></div>
    <dialog data-privacy-consent-dialog>
        <button type="button" data-privacy-consent-close>Close</button>
        <form data-privacy-consent-form>
            ${config.categories.map((name) => `<input type="checkbox" value="${name}">`).join('')}
            <p data-privacy-consent-signal hidden></p>
            <p data-privacy-consent-error hidden></p>
            <button type="submit">Save</button>
            <button type="submit" value="none">Essential only</button>
        </form>
        <div data-privacy-consent-withdrawn tabindex="-1" hidden></div>
    </dialog>`

// The page as every visitor gets it; only the cookies differ.
function page(
    body,
    { granted = null, cookies = [], url = 'https://www.example.test/' } = {},
) {
    const dom = new JSDOM(
        `<!doctype html><script type="application/json" id="capell-privacy-consent-config">${JSON.stringify(config)}</script>${body}${settings}`,
        { url, runScripts: 'outside-only' },
    )
    const { window } = dom
    const { document } = window
    window.HTMLDialogElement.prototype.showModal = function () {
        this.open = true
    }
    window.HTMLDialogElement.prototype.close = function () {
        this.open = false
        this.dispatchEvent(new window.Event('close'))
    }
    if (granted) document.cookie = choice(granted)
    cookies.forEach((cookie) => (document.cookie = cookie))
    window.fetch = async (address, init) => {
        if (init?.method === 'POST')
            document.cookie = choice(JSON.parse(init.body).categories)
        return { ok: true }
    }
    window.eval(source)
    const find = (selector) => document.querySelector(selector)
    return {
        window,
        document,
        find,
        link: () => find('[data-privacy-consent-settings] a'),
        dialog: () => find('[data-privacy-consent-dialog]'),
        box: (name) => find(`input[value="${name}"]`),
        ready: () => new Promise((resolve) => window.setTimeout(resolve, 20)),
    }
}

test('the link stands with the legal links of the theme, else at the end of its footer', async () => {
    const legal = page(
        '<footer><div id="legal" data-privacy-consent-place><a href="/imprint">Imprint</a></div></footer>',
    )
    await legal.ready()
    assert.equal(legal.link().closest('#legal') !== null, true)

    const plain = page(
        '<main><article><footer id="byline"></footer></article></main><footer id="site"></footer>',
    )
    await plain.ready()
    assert.equal(plain.link().closest('footer')?.id, 'site')

    const none = page('<main></main>')
    await none.ready()
    assert.equal(none.link().closest('footer'), null)
    assert.equal(none.find('[data-privacy-consent-settings]').hidden, false)
})

test('a site that placed the link itself gets no second one, and its own opens the choices', async () => {
    const own = page(
        '<footer><a id="own" href="https://www.example.test/privacy/consent">Cookies</a></footer>',
    )
    await own.ready()
    assert.equal(own.find('[data-privacy-consent-settings]').hidden, true)

    own.find('#own').click()
    assert.equal(own.dialog().open, true)
})

test('the choices open as they are now, and closing gives the focus back to the link', async () => {
    const view = page('', { granted: ['analytics'] })
    await view.ready()
    view.link().click()

    assert.equal(view.dialog().open, true)
    assert.equal(view.box('analytics').checked, true)
    assert.equal(view.box('marketing').checked, false)
    assert.deepEqual(
        [view.box('essential').checked, view.box('essential').disabled],
        [true, true],
    )

    view.find('[data-privacy-consent-close]').click()
    assert.equal(view.dialog().open, false)
    assert.equal(view.document.activeElement, view.link())
})

test('taking consent back removes what the scripts left, keeps the rest and says what stays', async () => {
    const view = page('', {
        granted: ['analytics', 'marketing'],
        cookies: [
            '_ga=1; domain=example.test; path=/',
            '_ga_ABC=1; path=/',
            '_fbp=1; path=/',
            'cart=1; path=/',
        ],
    })
    view.window.localStorage.setItem('_ga_store', '1')
    view.window.localStorage.setItem('cart', '1')
    await view.ready()
    view.link().click()
    view.box('analytics').checked = false
    view.find('[type="submit"]').click()
    await view.ready()

    assert.equal(view.window.CapellPrivacy.allows('analytics'), false)
    assert.doesNotMatch(view.document.cookie, /_ga/)
    assert.match(view.document.cookie, /_fbp=1/)
    assert.match(view.document.cookie, /cart=1/)
    assert.equal(view.window.localStorage.getItem('_ga_store'), null)
    assert.equal(view.window.localStorage.getItem('cart'), '1')
    assert.equal(view.find('[data-privacy-consent-withdrawn]').hidden, false)
    assert.equal(view.dialog().open, true)
})

test('one click takes everything back, and empties a frame that is showing', async () => {
    const view = page(
        '<iframe data-capell-consent="marketing" src="https://video.example/embed"></iframe>',
        { granted: ['analytics', 'marketing'] },
    )
    await view.ready()
    view.link().click()
    view.find('[value="none"]').click()
    await view.ready()

    assert.equal(view.window.CapellPrivacy.allows('analytics'), false)
    assert.equal(view.window.CapellPrivacy.allows('marketing'), false)
    assert.equal(view.find('iframe').getAttribute('src'), 'about:blank')
    assert.equal(view.find('iframe').dataset.src, 'https://video.example/embed')
})

test('what a running script wrote after the refusal is gone on the next page', async () => {
    const next = page('', { granted: [], cookies: ['_ga=2; path=/'] })
    assert.doesNotMatch(next.document.cookie, /_ga/)

    // Somebody who has not chosen yet has refused nothing.
    const undecided = page('', { cookies: ['_ga=2; path=/'] })
    assert.match(undecided.document.cookie, /_ga=2/)
})
