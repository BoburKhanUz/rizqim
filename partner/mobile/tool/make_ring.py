#!/usr/bin/env python3
"""Synthesises the order alarm of the partner app: android/app/src/main/res/raw/order_alert.wav.

The sound is computed here from sine waves and nothing else: no sample, no recording, no third-party file, so there
is no licence to ask about. Standard library only; the output is reproducible (the check allows one step of the
16-bit scale per sample, for a C library whose sine rounds the last bit differently).

    python3 tool/make_ring.py            # writes the file
    python3 tool/make_ring.py --check    # exit 1 when the file in the repository is not what this script makes

Why it sounds the way it does (docs/PHASE8_PLAN.md 4.2: "ilova ichidagi 25-30 soniyalik qo'ng'iroq"):
* loud on a phone speaker: the energy sits between 1.4 and 3.6 kHz, where small speakers are most efficient and the
  ear most sensitive, and a soft clipper raises the average level close to the peak (crest factor about 3 dB);
* unlike an ordinary notification: not one short chime but a two-tone "ring-ring" in bursts that goes on for 28 s
  and rises in pitch every second phrase, closer to a telephone or a kitchen timer than to a message tone;
* loops cleanly: the system repeats it (FLAG_INSISTENT) and the fallback service loops it; the file starts and ends
  in silence at a phrase boundary.
"""

import hashlib
import math
import struct
import sys
from pathlib import Path

RATE = 32_000  # Hz; the highest partial below is 7.2 kHz
SECONDS = 28.0  # 14 phrases of 2 s
PEAK = 0.97  # of full scale
OUT = Path(__file__).resolve().parent.parent / "android/app/src/main/res/raw/order_alert.wav"

# One phrase is 2 s: two "rings" of four 85 ms two-tone bursts, then a rest. (start in s, low Hz, high Hz)
BURST = 0.085
GAP = 0.035


def phrase_bursts(shift: float) -> list[tuple[float, float, float]]:
    low, high = 1480.0 * shift, 1865.0 * shift  # a major third apart: bright, not harsh
    bursts = []
    for ring_start in (0.0, 0.62):
        for i in range(4):
            start = ring_start + i * (BURST + GAP)
            # the bursts alternate between the two tones' order, which gives the "trill" of a ringing phone
            bursts.append((start, low if i % 2 == 0 else high, high if i % 2 == 0 else low))
    return bursts


def envelope(t: float, length: float) -> float:
    """4 ms raised-cosine edges: no click, and nearly the whole burst at full level."""
    edge = 0.004
    if t < 0 or t > length:
        return 0.0
    if t < edge:
        return 0.5 - 0.5 * math.cos(math.pi * t / edge)
    if t > length - edge:
        return 0.5 - 0.5 * math.cos(math.pi * (length - t) / edge)
    return 1.0


def render() -> bytes:
    total = int(RATE * SECONDS)
    samples = [0.0] * total
    phrases = int(SECONDS / 2.0)
    for p in range(phrases):
        # every second phrase a whole tone higher: the ear does not get used to it
        shift = 1.0 if p % 2 == 0 else 2.0 ** (2.0 / 12.0)
        for start, f1, f2 in phrase_bursts(shift):
            first = int((p * 2.0 + start) * RATE)
            for n in range(int(BURST * RATE)):
                t = n / RATE
                value = (
                    0.55 * math.sin(2 * math.pi * f1 * t)
                    + 0.45 * math.sin(2 * math.pi * f2 * t)
                    + 0.30 * math.sin(2 * math.pi * 2 * f1 * t)  # second partials: energy up to 3.7 kHz
                    + 0.20 * math.sin(2 * math.pi * 2 * f2 * t)
                )
                samples[first + n] += envelope(t, BURST) * value
    # soft clip (tanh) with drive: louder on average for the same peak
    clipped = [math.tanh(2.2 * s) for s in samples]
    top = max(abs(s) for s in clipped)
    frames = b"".join(struct.pack("<h", int(round(s / top * PEAK * 32767))) for s in clipped)
    header = b"RIFF" + struct.pack("<I", 36 + len(frames)) + b"WAVE"
    fmt = b"fmt " + struct.pack("<IHHIIHH", 16, 1, 1, RATE, RATE * 2, 2, 16)
    return header + fmt + b"data" + struct.pack("<I", len(frames)) + frames


def same(a: bytes, b: bytes) -> bool:
    """Equal headers and every sample within one step."""
    if len(a) != len(b) or a[:44] != b[:44]:
        return False
    count = (len(a) - 44) // 2
    x = struct.unpack(f"<{count}h", a[44:])
    y = struct.unpack(f"<{count}h", b[44:])
    return all(abs(p - q) <= 1 for p, q in zip(x, y))


def main() -> int:
    data = render()
    digest = hashlib.sha256(data).hexdigest()
    if "--check" in sys.argv:
        if not OUT.exists() or not same(OUT.read_bytes(), data):
            print(f"{OUT} is not what tool/make_ring.py makes (expected sha256 {digest})", file=sys.stderr)
            return 1
        print(f"ok {digest}")
        return 0
    OUT.parent.mkdir(parents=True, exist_ok=True)
    OUT.write_bytes(data)
    print(f"{OUT} {len(data)} bytes sha256 {digest}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
