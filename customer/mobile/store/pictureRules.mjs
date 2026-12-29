// What Google asks of the listing's pictures (support.google.com/googleplay/android-developer/answer/9866151), and the
// drawings made of the app's own mark (android/app/src/main/res/drawable/ic_mark.xml).
export const ICON = { width: 512, height: 512, alpha: true, bytes: 1024 * 1024 }
export const WIDE = { width: 1024, height: 500, alpha: false, bytes: 15 * 1024 * 1024 }
export const SCREEN = { width: 1080, height: 1920, alpha: false, bytes: 8 * 1024 * 1024 }

export function pngProblems(bytes, rule) {
  if (bytes.length < 26 || bytes.toString('latin1', 1, 4) !== 'PNG') return ['not a PNG']
  const [width, height, colour] = [bytes.readUInt32BE(16), bytes.readUInt32BE(20), bytes[25]]
  const problems = []
  if (width !== rule.width || height !== rule.height) problems.push(`${width} x ${height}, not ${rule.width} x ${rule.height}`)
  if (!rule.alpha && (colour === 4 || colour === 6)) problems.push('has a transparent layer')
  if (bytes.length > rule.bytes) problems.push(`${bytes.length} bytes, ${rule.bytes} allowed`)
  return problems
}

const attribute = (tag, name) => new RegExp(`android:${name}="([^"]*)"`).exec(tag)?.[1]

// The shapes of the vector drawable as SVG, in its own coordinates
function shapes(xml) {
  const gradients = []
  const paths = [...xml.matchAll(/<path\b([^>]*?)(?:\/>|>([\s\S]*?)<\/path>)/g)].map(([, tag, inside = '']) => {
    const gradient = /<gradient\b[^>]*>/.exec(inside)?.[0]
    let fill = attribute(tag, 'fillColor') ?? 'none'
    if (gradient) {
      const g = (name) => attribute(gradient, name)
      fill = `url(#g${gradients.length})`
      gradients.push(`<linearGradient id="g${gradients.length}" gradientUnits="userSpaceOnUse" x1="${g('startX')}" y1="${g('startY')}" x2="${g('endX')}" y2="${g('endY')}"><stop stop-color="${g('startColor')}"/><stop offset="1" stop-color="${g('endColor')}"/></linearGradient>`)
    }
    const stroke = attribute(tag, 'strokeColor')
    const line = stroke ? ` stroke="${stroke}" stroke-width="${attribute(tag, 'strokeWidth')}" stroke-linecap="${attribute(tag, 'strokeLineCap') ?? 'butt'}"` : ''
    return `<path d="${attribute(tag, 'pathData')}" fill="${fill}"${line}/>`
  })
  const group = /<group\b[^>]*>/.exec(xml)?.[0] ?? ''
  const at = (name) => attribute(group, name)
  return `<defs>${gradients.join('')}</defs><g transform="translate(${at('translateX')} ${at('translateY')}) scale(${at('scaleX')} ${at('scaleY')})">${paths.join('')}</g>`
}

/** The mark on white, corner to corner: Google rounds the corners itself. The 72 of the 108 units a launcher shows. */
export const iconSvg = (xml, size) =>
  `<svg xmlns="http://www.w3.org/2000/svg" width="${size}" height="${size}" viewBox="18 18 72 72" style="display:block"><rect x="18" y="18" width="72" height="72" fill="#FFFFFF"/>${shapes(xml)}</svg>`

/** The wide picture: the mark, the name and one line. What matters is away from the edges, which Play may cut. */
export const widePage = (xml, line, dishes) => `<!doctype html><style>
  body{margin:0;width:${WIDE.width}px;height:${WIDE.height}px;display:flex;align-items:center;gap:40px;box-sizing:border-box;padding:0 72px;background:linear-gradient(120deg,#FFF7ED,#FED7AA);font-family:system-ui,sans-serif;color:#1C1917;overflow:hidden}
  .words{flex:1}.words>div{width:132px;height:132px;border-radius:30px;overflow:hidden}
  h1{font-size:76px;line-height:1;margin:28px 0 14px;letter-spacing:-1px}p{font-size:32px;line-height:1.25;margin:0;color:#7C2D12}
  .dishes{display:grid;grid-template-columns:repeat(2,196px);gap:20px}.dishes>div{width:196px;height:147px;border-radius:28px;overflow:hidden}.dishes svg{width:100%;height:100%;display:block}
</style><div class="words"><div>${iconSvg(xml, 132)}</div><h1>Rizqim</h1><p>${line}</p></div><div class="dishes">${dishes.map((dish) => `<div>${dish}</div>`).join('')}</div>`
