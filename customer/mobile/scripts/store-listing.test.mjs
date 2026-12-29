// The texts of the Play listing (store/listing): Google's lengths, and nothing its rules or the app contradict.
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const LANGUAGES = ['uz', 'ru', 'en']
// Google counts characters, not bytes (support.google.com/googleplay/android-developer/answer/9859152)
const LIMITS = { title: 30, short: 80, full: 4000 }
const read = (language, part) => readFileSync(new URL(`../store/listing/${language}/${part}.txt`, import.meta.url), 'utf8').trimEnd()

for (const language of LANGUAGES) {
  for (const [part, limit] of Object.entries(LIMITS)) {
    test(`${language}: the ${part} fits Google's ${limit} characters`, () => {
      const text = read(language, part)
      assert.ok(text.length > 0)
      assert.ok([...text].length <= limit, `${[...text].length} characters, ${limit} allowed`)
      if (part !== 'full') assert.ok(!text.includes('\n'))
    })
  }

  test(`${language}: no ranking, price or call to install, no other company's name, no contacts`, () => {
    const text = Object.keys(LIMITS).map((part) => read(language, part)).join('\n')
    assert.doesNotMatch(text, /№ ?1|#1|\bbest\b|\btop\b|discount|download|install|eng yaxshi|chegirma|yuklab|o'rnat|лучш|скидк|скача|установ/i)
    assert.doesNotMatch(text, /uzum|yandex|express ?24|wolt|google/i)
    assert.doesNotMatch(text, /@|https?:|\+998|\p{Extended_Pictographic}/u)
  })
}

// Play has no Uzbek listing: the default one holds the Uzbek text with the English below it (docs/CUSTOMER_APP.md, 8)
test('the Uzbek and the English text fit one description together', () => {
  assert.ok([...`${read('uz', 'full')}\n\nEnglish\n\n${read('en', 'full')}`].length <= LIMITS.full)
})
