// The steps a person does by hand, in the order the page shows them, and the probes each one fills.
// kind: probe (runs PROBES[id]), perf / cold (hand over to spike-boot.js inside the Mini App), chained (started by the
// step before it).
export const MANUAL_STEPS = [
  { id: 'session', kind: 'probe', probes: ['session'], then: 'refreshKill' },
  { id: 'refreshKill', kind: 'chained', probes: ['refreshKill'] },
  { id: 'payReturn', kind: 'probe', probes: ['payReturn'] },
  { id: 'push', kind: 'probe', probes: ['push'] },
  { id: 'keyboard', kind: 'probe', probes: ['keyboard'] },
  { id: 'back', kind: 'probe', probes: ['back'] },
  { id: 'edgeBack', kind: 'probe', probes: ['edgeBack'] },
  { id: 'stripDrag', kind: 'probe', probes: ['stripDrag'] },
  { id: 'geolocation', kind: 'probe', probes: ['geolocation'] },
  { id: 'fontScale', kind: 'probe', probes: ['fontScale'] },
  { id: 'perf', kind: 'perf', probes: ['catalog', 'tap', 'transition', 'scroll', 'longFrame'] },
  { id: 'coldStart', kind: 'cold', probes: ['coldStart'] },
  { id: 'warmStart', kind: 'probe', probes: ['warmStart'] },
]
