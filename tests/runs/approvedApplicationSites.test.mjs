import assert from 'node:assert/strict'
import test from 'node:test'
import { approvedApplicationLabel } from '../../resources/js/utils/approvedApplicationSites.ts'

const rules = [
    { host: 'docs.google.com', path: '/forms', label: 'Google Forms' },
    { host: 'forms.gle', path: '/', label: 'Google Forms' },
    { host: 'discord.com', path: '/channels', label: 'Discord' },
]
const label = url => approvedApplicationLabel(new URL(url), rules)

test('matches an approved HTTPS host or path including nested forms and query parameters', () => {
    for (const url of ['https://forms.gle/abc', 'https://docs.google.com/forms', 'https://DOCS.Google.com:443/forms/d/e/abc/viewform?usp=sharing']) {
        assert.equal(label(url), 'Google Forms')
    }
    assert.equal(label('https://discord.com/channels/1378064904904249475/1580573889941995683'), 'Discord')
})

test('keeps the warning outside the configured host, origin or path', () => {
    for (const url of ['http://forms.gle/abc', 'https://forms.gle:8443/abc', 'https://user@forms.gle/abc',
        'https://forms.gle.example.org/abc', 'https://sub.forms.gle/abc', 'https://docs.google.com/forms-old',
        'https://docs.google.com/forms/../document', 'https://docs.google.com/forms/a%2Fb', 'https://discord.com/invite/example']) {
        assert.equal(label(url), null)
    }
    assert.equal(approvedApplicationLabel(new URL('https://forms.gle/abc'), []), null)
})
