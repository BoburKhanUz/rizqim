#!/usr/bin/env python3
"""Synthesises the courier app's offer ring: android/app/src/main/res/raw/courier_offer.wav.

The sound is computed here from sine waves and nothing else: no sample, no recording, no third-party file, so there
is no licence to ask about. Standard library only; the output is reproducible (the check allows one step of the
16-bit scale per sample, for a C library whose sine rounds the last bit differently).

    python3 tool/make_offer_ring.py            # writes the file
    python3 tool/make_offer_ring.py --check    # exit 1 when the file in the repository is not what this script makes

Why it sounds the way it does (docs/PHASE7_PLAN.md 7.4: "ilova ichidagi 25-30 soniyalik qo'ng'iroq"):
* heard from a pocket on a cheap phone speaker: the energy sits between 1.3 and 6 kHz, where small speakers are
  most efficient, and a soft clipper raises the average level close to the peak;
* not a message tone: three rising notes, said twice in each phrase, for 26 seconds, a step higher every fourth
  phrase; and not the partner app's two-tone trill either, so a person who has both apps tells them apart;
* loops cleanly: the notification sound plays it once, the in-app ring loops it (DeviceChannel.kt); the file starts
  and ends in silence at a phrase boundary.
"""

import math
import struct
import sys
from pathlib import Path

RATE = 16_000  # Hz; the highest partial below is under 7 kHz
PHRASE = 1.3  # s
PHRASES = 20  # 26 s
PEAK = 0.97  # of full scale
OUT = Path(__file__).resolve().parent.parent / "android/app/src/main/res/raw/courier_offer.wav"

NOTE = 0.11  # s, one note
STEP = 0.14  # s, from one note's start to the next
NOTES = (1318.5, 1661.2, 1975.5)  # E6, G#6, B6: a rising major triad
CALLS = (0.0, 0.52)  # the three notes are said twice in a phrase, then a rest


def envelope(t: float) -> float:
    """A struck bell: 3 ms attack, then a decay that still holds a third of the level at the note's end."""
    if t < 0 or t > NOTE:
        return 0.0
    attack = 0.003
    release = 0.006
    level = math.exp(-10.0 * t)
    if t < attack:
        level *= 0.5 - 0.5 * math.cos(math.pi * t / attack)
    if t > NOTE - release:
        level *= 0.5 - 0.5 * math.cos(math.pi * (NOTE - t) / release)
    return level


def sample(t: float) -> float:
    index = int(t / PHRASE)
    local = t - index * PHRASE
    # every fourth phrase a whole tone higher, then back: the ear does not get used to it
    shift = 1.1225 if index % 4 == 3 else 1.0
    value = 0.0
    for call in CALLS:
        for i, freq in enumerate(NOTES):
            start = call + i * STEP
            level = envelope(local - start)
            if level == 0.0:
                continue
            phase = 2.0 * math.pi * freq * shift * (local - start)
            # the fundamental, an octave and a twelfth: bright like a small bell
            value += level * (math.sin(phase) + 0.45 * math.sin(2.0 * phase) + 0.2 * math.sin(3.0 * phase))
    # soft clipper: louder on average without leaving full scale
    return math.tanh(2.6 * value)


def render() -> bytes:
    total = int(RATE * PHRASE * PHRASES)
    values = [sample(i / RATE) for i in range(total)]
    top = max(abs(v) for v in values)
    scale = PEAK * 32767.0 / top
    frames = struct.pack("<%dh" % total, *(int(round(v * scale)) for v in values))
    header = b"RIFF" + struct.pack("<I", 36 + len(frames)) + b"WAVE"
    header += b"fmt " + struct.pack("<IHHIIHH", 16, 1, 1, RATE, RATE * 2, 2, 16)
    header += b"data" + struct.pack("<I", len(frames))
    return header + frames


def same(a: bytes, b: bytes) -> bool:
    if len(a) != len(b) or a[:44] != b[:44]:
        return False
    count = (len(a) - 44) // 2
    left = struct.unpack("<%dh" % count, a[44:])
    right = struct.unpack("<%dh" % count, b[44:])
    return all(abs(x - y) <= 1 for x, y in zip(left, right))


def main() -> int:
    data = render()
    if "--check" in sys.argv[1:]:
        if not OUT.exists() or not same(OUT.read_bytes(), data):
            print("courier_offer.wav is not the output of tool/make_offer_ring.py", file=sys.stderr)
            return 1
        return 0
    OUT.write_bytes(data)
    print("%s: %d bytes, %.1f s" % (OUT.name, len(data), (len(data) - 44) / 2 / RATE))
    return 0


if __name__ == "__main__":
    sys.exit(main())
