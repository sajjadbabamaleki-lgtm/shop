# An original 22.5s track at 128 BPM, synthesised from nothing, so the reel
# carries no licensed music. Structure follows the video's beat grid:
#   bar 1  (0.000-1.875)  hook: impact on frame 0, stabs, kick
#   bar 2  (1.875-3.750)  build: snare roll, noise riser, gap
#   bars 3-11 (3.750-20.63)  drop: four-on-floor, clap, hats, pumping bass + chords
#   bar 12 (20.63-22.5)      outro: final hit, chords ring out
import numpy as np, wave, sys

SR = 44100
BPM = 128
BEAT = 60 / BPM
BAR = BEAT * 4
DUR = 22.5
N = int(SR * DUR)
L = np.zeros(N); R = np.zeros(N)
rng = np.random.default_rng(7)

def put(sig, t, gain=1.0, pan=0.0):
    i = int(t * SR)
    if i >= N: return
    s = sig[: N - i] * gain
    L[i:i+len(s)] += s * (1 - max(0, pan))
    R[i:i+len(s)] += s * (1 + min(0, pan))

def env(n, a=0.002, d=0.2):
    t = np.arange(n) / SR
    e = np.minimum(1, t / a) * np.exp(-t / d)
    return e

def lp(x, cut):
    a = np.exp(-2 * np.pi * cut / SR); y = np.zeros_like(x); p = 0.0
    for i in range(len(x)):
        p = (1 - a) * x[i] + a * p; y[i] = p
    return y

def hp(x, cut): return x - lp(x, cut)

def kick(big=False):
    n = int(SR * (0.6 if big else 0.35)); t = np.arange(n) / SR
    f = 45 + 110 * np.exp(-t * 28)
    ph = 2 * np.pi * np.cumsum(f) / SR
    s = np.sin(ph) * np.exp(-t / (0.35 if big else 0.18))
    click = rng.standard_normal(n) * np.exp(-t * 400) * 0.3
    return np.tanh((s + click) * 1.6)

def clap():
    n = int(SR * 0.3); t = np.arange(n) / SR
    no = hp(rng.standard_normal(n), 900)
    e = np.exp(-t / 0.09)
    for k in (0.0, 0.011, 0.022):
        e += (t >= k) * np.exp(-np.maximum(0, t - k) / 0.008) * 0.8
    return no * e * 0.5

def hat(open_=False):
    n = int(SR * (0.18 if open_ else 0.05)); t = np.arange(n) / SR
    return hp(rng.standard_normal(n), 7000) * np.exp(-t / (0.06 if open_ else 0.015)) * 0.35

def saw(f, n, detune=0.0):
    t = np.arange(n) / SR
    return 2 * ((t * f * (1 + detune)) % 1) - 1

def note(m): return 440 * 2 ** ((m - 69) / 12)

# A minor: Am - F - C - G, one chord per bar
CHORDS = [[57, 60, 64], [53, 57, 60], [48, 52, 55, 60], [55, 59, 62]]
ROOTS = [45, 41, 48, 43]

def impact():
    n = int(SR * 1.4); t = np.arange(n) / SR
    boom = np.sin(2 * np.pi * np.cumsum(30 + 60 * np.exp(-t * 6)) / SR) * np.exp(-t / 0.7)
    crash = hp(rng.standard_normal(n), 3000) * np.exp(-t / 0.5) * 0.4
    return np.tanh(boom * 1.4) + crash

def whoosh(length=0.5, up=True):
    n = int(SR * length); t = np.arange(n) / SR
    no = rng.standard_normal(n)
    e = (t / length) ** 2 if up else np.exp(-t / (length / 3))
    return hp(no, 2500) * e * 0.35

# --- hook (bar 1)
put(impact(), 0, 0.9)
for b in range(4):
    put(kick(big=(b == 0)), b * BEAT, 0.9)
for k in range(8):  # stabs on 8ths, one per colour flash
    m = CHORDS[0][k % 3] + 12
    n = int(SR * 0.18); s = sum(saw(note(m), n, d) for d in (-0.006, 0, 0.006)) / 3
    put(lp(s, 3500) * env(n, 0.002, 0.07), k * BEAT / 2, 0.22, pan=(-0.4 if k % 2 else 0.4))

# --- build (bar 2)
t0 = BAR
for i in range(16):  # snare roll accelerating feel: 16ths with rising gain
    put(clap(), t0 + i * BEAT / 4, 0.12 + 0.5 * i / 16)
n = int(SR * BAR); tt = np.arange(n) / SR
riser = hp(rng.standard_normal(n), 1200) * (tt / BAR) ** 2.5 * 0.5
sweep = np.sin(2 * np.pi * np.cumsum(200 + 1400 * (tt / BAR) ** 2) / SR) * (tt / BAR) ** 2 * 0.15
put(riser + sweep, t0)
put(kick(), t0, 0.8); put(kick(), t0 + BEAT * 2, 0.8)
# leave the last 8th silent before the drop (gap): cut it out
g0, g1 = int((2 * BAR - BEAT / 2) * SR), int(2 * BAR * SR)
L[g0:g1] *= 0.05; R[g0:g1] *= 0.05

# --- drop (bars 3..10) and outro (bars 11..12)
DROP = 2 * BAR
END_DROP = 11 * BAR
put(impact(), DROP, 0.8)
side = np.ones(N)  # sidechain envelope
for b in range(int((END_DROP - DROP) / BEAT)):
    t = DROP + b * BEAT
    put(kick(), t, 0.95)
    i = int(t * SR); m = int(0.22 * SR)
    side[i:i+m] = np.minimum(side[i:i+m], 0.25 + 0.75 * (np.arange(min(m, N - i)) / m))
    if b % 2 == 1: put(clap(), t, 0.55)
    put(hat(), t + BEAT / 2, 0.8, pan=0.25)
    put(hat(), t + BEAT / 4, 0.3, pan=-0.25); put(hat(), t + 3 * BEAT / 4, 0.3, pan=-0.25)
    if b % 4 == 3: put(hat(True), t + BEAT / 2, 0.5)

# whooshes into each scene change
for tc in (3.75, 9.375, 11.25, 15.0, 18.75):
    put(whoosh(0.45), tc - 0.45, 0.8)

bass = np.zeros(N); pads = np.zeros(N); arp = np.zeros(N)
for bar in range(2, 12):
    ci = (bar - 2) % 4; t = bar * BAR
    for e8 in range(8):
        if bar >= 11 and e8 > 0: break
        n = int(SR * (BEAT / 2 if bar < 11 else BAR))
        f = note(ROOTS[ci] - 12 + (12 if e8 % 2 else 0))
        s = (saw(f, n) + saw(f, n, 0.004)) / 2
        s = lp(s, 600) * env(n, 0.003, 0.18 if bar < 11 else 0.9)
        i = int((t + e8 * BEAT / 2) * SR); bass[i:i+len(s)] += s[: N - i]
    n = int(SR * (BAR if bar < 11 else BAR * 2))
    if bar >= 12: break
    ch = np.zeros(n)
    for m in CHORDS[ci]:
        for d in (-0.008, -0.003, 0.003, 0.008):
            ch += saw(note(m), n, d)
    ch = lp(ch / 12, 2400) * env(n, 0.02, 1.6 if bar < 11 else 1.2)
    i = int(t * SR); pads[i:i+len(ch)] += ch[: N - i]
    if 3 <= bar < 11:  # pluck arpeggio, 16ths
        seq = CHORDS[ci] + [CHORDS[ci][1] + 12]
        for k in range(16):
            m = seq[k % len(seq)] + 12; nn = int(SR * 0.12)
            s = lp(saw(note(m), nn), 5000) * env(nn, 0.001, 0.05)
            j = int((t + k * BEAT / 4) * SR); arp[j:j+nn] += s[: N - j] * (0.7 if k % 4 == 0 else 0.45)

put(impact(), END_DROP, 0.7)
L += bass * side * 0.55; R += bass * side * 0.55
L += pads * side * 0.32; R += np.roll(pads, 220) * side * 0.32
L += arp * side * 0.10; R += np.roll(arp, 600) * side * 0.10

# fade the tail
f = int(SR * 0.8); fade = np.linspace(1, 0, f)
L[-f:] *= fade; R[-f:] *= fade
mx = max(np.abs(L).max(), np.abs(R).max())
L = np.tanh(L / mx * 1.3) * 0.92; R = np.tanh(R / mx * 1.3) * 0.92
out = np.stack([L, R], 1)
with wave.open(sys.argv[1], 'wb') as w:
    w.setnchannels(2); w.setsampwidth(2); w.setframerate(SR)
    w.writeframes((out * 32767).astype('<i2').tobytes())
print('ok', DUR)
