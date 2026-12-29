// The rules of the listing's pictures (store/pictureRules.mjs) and the mark they are drawn from.
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { ICON, SCREEN, WIDE, iconSvg, pngProblems } from '../store/pictureRules.mjs'

function png(width, height, colour, size = 100) {
  const bytes = Buffer.alloc(size)
  Buffer.from('89504e470d0a1a0a0000000d49484452', 'hex').copy(bytes)
  bytes.writeUInt32BE(width, 16)
  bytes.writeUInt32BE(height, 20)
  bytes[24] = 8
  bytes[25] = colour
  return bytes
}
const RGB = 2
const RGBA = 6

test("Google's sizes are the ones asked for", () => {
  assert.deepEqual([ICON.width, ICON.height, WIDE.width, WIDE.height, SCREEN.width, SCREEN.height], [512, 512, 1024, 500, 1080, 1920])
})

test('a picture of another size, with a transparent layer or too heavy is refused', () => {
  assert.deepEqual(pngProblems(png(1080, 1920, RGB), SCREEN), [])
  assert.match(pngProblems(png(1080, 2400, RGB), SCREEN)[0], /1080 x 2400/)
  assert.match(pngProblems(png(1080, 1920, RGBA), SCREEN)[0], /transparent/)
  assert.match(pngProblems(png(1024, 500, RGBA), WIDE)[0], /transparent/)
  // The icon is the one Google wants with 32 bits
  assert.deepEqual(pngProblems(png(512, 512, RGBA), ICON), [])
  assert.match(pngProblems(png(512, 512, RGBA, 1024 * 1024 + 1), ICON)[0], /1048577 bytes/)
  assert.deepEqual(pngProblems(Buffer.from('jpeg'), WIDE), ['not a PNG'])
})

test("the icon is the phone's own mark: every shape and colour of it", () => {
  const xml = readFileSync(new URL('../android/app/src/main/res/drawable/ic_mark.xml', import.meta.url), 'utf8')
  const svg = iconSvg(xml, 512)
  for (const [, path] of xml.matchAll(/android:pathData="([^"]+)"/g)) assert.ok(svg.includes(path))
  for (const [colour] of xml.matchAll(/#[0-9A-F]{6}/g)) assert.ok(svg.includes(colour))
  assert.doesNotMatch(svg, /undefined|android/)
})
