# VikyPlus — notes for whoever picks this up next

## ⛔ What the base stylesheet is built on never leaves this file.

«نباید تو فایل هیچ اشاره ای به قالب آماده کنی 😐 هیچوقت هیچ جا» — said about a
briefing document written for the client to take into a meeting.

**Never name the bought template, its marketplace, or the fact that one exists
in anything a person outside this repository reads.** That means documents and
briefs written for the client, anything they might forward, pull request bodies
and titles, commit messages that describe the shop to somebody, comments in
files a third party is given, and any page the site itself serves. When the
subject cannot be avoided, the true and sufficient sentence is that every
deliberate visual decision lives in `tweaks.css`, loaded last, each block
carrying its reasoning and its measurements.

The engineering notes below — «قالب قبلی» in Codenames especially — still say
what the base layer is, because a production incident was caused by it and the
next session cannot diagnose that failure without knowing. That is the one
exception, it is internal, and it is not licence to mention it anywhere else.
If the client asks for it gone from here too, that entry has to be rewritten
rather than deleted, or the incident becomes unexplainable.

## ⛔ `main` is the work and `main` is the site — read this before you touch anything.

**The client runs several sessions on this repository at once, from more than
one account.** You are probably not the only one working right now. Everything
in this block exists because of that.

**`main` is the only branch that reaches the live site.** Work wherever you
like; a push to a working branch runs the whole test suite and deploys
*nothing*. A change is «فرستاده شده» when `main` carries it and not before.

### ⛔ Ship only when the client says so — one deploy per batch

«همه تغییرات رو باید ما بسازیم … و یک جا و یک باره انتشارش کنیم، چون … کردیتای
لیارامون زود تمام میشه» (2026-12-01). Every push to `main` is a Liara deploy and
costs the shop credit. So: build, test and commit on the working branch (that
deploys nothing), **and push to `main` only when the client explicitly asks for
the finished batch to go live** — not after each change, and not on «ادامه
بده». Say plainly at the end of each piece of work that it is saved but not
live yet.
**Before that push, show the client the batch** — «قبلش میای به من نشون میدی
که … این قبلشه … این بعدشه»: a before/after of every change waiting on the
working branch (what `main` serves now against what it will serve), in plain
Persian and with screenshots where something can be seen, so they know what
the deploy is about to do before they say «بفرست».

### ⛔ Speak to the client in Persian, always

«فارسی باید حرف بزنی، فارسی» (2026-12-01, said twice in one session). Every
message to the client is in plain Persian — reports, questions, deploy results,
before/after summaries — with no slipping back into English partway through.
Code, commit messages and these notes stay in English.

### Start every session here

```
git fetch origin main
git merge origin/main          # or branch from it, if you are starting fresh
```

### Ship like this

```
git fetch origin main
git merge origin/main          # again — somebody may have shipped meanwhile
# run the checks, then:
git push origin HEAD:main
```

If that push is rejected, `main` moved while you worked. Merge it and push
again. **Never force.** A rejected push is the system working; a forced one is
somebody's afternoon deleted.

### Why it is arranged this way

The workflow used to name four branches as deploy branches, and every one of
them deployed *its own tree* to the same Liara app. There is no merge step in a
deploy, so the live site was never a combination of two branches — it was
whichever pushed last, whole. On 2026-08-15 two sessions ran in parallel and the
second one's pushes silently replaced the first one's work on the live site
while losing nothing in git:

```
#214  07:12  shop-search-filter-height   its work live
#215  08:59  shoe-store-ui-review        that work gone from the site
```

The client found it on their phone hours later — «چرا موارد برمیگرده به نسخه
قبل؟ این چه ایراد مزخرفیه؟» — because nothing anywhere had gone red. Before
that, the opposite failure: `main` sat **88 commits behind**, a session spent an
afternoon building on it, and the reply was «این دیگه چه کوفتیه؟ داری رو جای
اشتباه کار میکنی».

Both are the same disease — no single answer to "what is the site?" — and one
deploy branch is the cure for both. A guard in the deploy job closes the last
gap: it refuses to deploy anything that is not the current tip of `main`, so two
pushes landing together cannot end with the older tree going live. A superseded
run goes red on purpose. Red means "this did not ship", which is the truth, and
the truth on a screen is the whole point.

**Do not add branch names back to `on.push`.** If a branch needs to be seen
running, that is what `php artisan serve` and the Netlify preview are for.

**`HANDOFF.md` says what is finished, what is not, and which numbers the
finished part is not allowed to lose. Read it after this.**

An Iranian shoe and bag storefront (vikyplus.ir) built on the ThemeForest
"Erna" HTML template. The page being worked on is the RTL Persian preview.

## The build goes to Liara. It does not go to Netlify.

**The deliverable is the Laravel app in `storefront/`, and the only place a
change is «فرستاده شده» is Liara.** One session sent a build to Netlify instead;
the client saw an old page and had no way to tell why. So, plainly:

- **Deploy target: Liara**, app `vikyplus`, at <https://vikyplus.liara.run>,
  eventually vikyplus.ir. It is driven by
  `.github/workflows/deploy-liara.yml` — tests, then Pint, then
  `liara deploy` — and by nothing else. Nobody runs a deploy by hand.
- **The only trigger is a push to `main`.** This bullet used to name a list of
  deploy branches and it is the list that caused the accident in the block at
  the top of this file; there is no list any more. `on.push` has no branch
  filter at all, so **every** branch runs the whole suite — that is the signal
  a working branch needs — and the deploy job alone is gated, on
  `github.ref == 'refs/heads/main'`. A pull request is barred from deploying
  explicitly, and so is the "Run workflow" button pointed at another ref.
  Pushing a working branch therefore ships *nothing*, on purpose: to ship,
  bring `main` up and push `main`.
- **After a push, say what happened.** The client asks «بیلد تغییراتو بفرست»
  after every change and means the Liara deploy specifically. Read the run's
  three jobs (Tests, What the live site sends, Deploy to Liara) and report the
  conclusion of each. This container's proxy still answers 403 for
  vikyplus.liara.run and vikyplus.ir, so nothing here can curl the site.
- **✅ THE PROBE CAN SEE AGAIN, measured on run #824, 2026-09-20.** All
  fifteen paths answered **200 on both hosts**, and the whole job took **37
  seconds** rather than the 2h17m it used to spend in `curl`. The network path
  recovered — which matches the note further down that a runner reached the
  live site again on 19 Sept. **So the blackout described below is history,
  not the current state**, and the timings under it *can* be refreshed from
  here: re-run the probe rather than planning around the August table.
  What it says now, from a runner (`wait` is one round trip plus the server's
  own work; a static file on the same connection waits ~182ms):

  | | wait | app | php | db | queries |
  | --- | ---: | ---: | ---: | ---: | ---: |
  | `/` | 1,053ms | 868ms | 588ms | 281ms | **41** |
  | `/products` | 996ms | 812ms | 417ms | 395ms | 40 |
  | `/cart` | 570ms | 384ms | 247ms | 137ms | 11 |

  Two things in that table are not what this file says elsewhere: the home
  page is **41 queries** where the note below records 35, and vikyplus.ir was
  measurably slower than the Liara address on the same run (`/products` 1,894ms
  against 996ms), which is one sample and not yet a finding. The conclusion
  below — that it is the machine and not a code path — is untouched by any of
  this and still stands.
  The paragraphs that follow are kept because they are the only record of what
  a blind probe looks like, and `continue-on-error: true` still means a future
  blackout will hide behind a green tick exactly as this one did.

- **⛔ IT WAS BLIND FROM 2026-09-07 TO SOME TIME BEFORE 2026-09-19, AND IT DID
  NOT GO RED.**
  Read this before trusting anything below it or planning to "just re-run the
  probe". On the last two runs on `main` — #772 (07 Sept) and #776 (09 Sept) —
  **every one of the fifteen paths came back `http_code 000` on both hosts**,
  and each run sat in `curl` for **2h17m** doing it. The shape is the same both
  times and it is specific: DNS resolves in about half a second, then
  `tcp 0.000000` — the connection never opens at all.

  **That is almost certainly a network path, not the site.** A dead application
  behind Liara's edge answers 502; it does not swallow the TCP handshake. And
  the 502 the client's own visitors see is itself the proof that the edge is up
  and answering from inside Iran. What has stopped working is a GitHub runner
  reaching an Iranian host, which is not something this repository can fix.

  The consequences are what matter here. **Nothing in CI can see the live site
  any more** — that includes the "a runner *can* reach the site" trick recorded
  further down as the tool for any question whose answer is only on production;
  it worked in August and does not now, so re-check it before planning around
  it. It also means `continue-on-error: true` is doing exactly what it was
  written to do and hiding a total blackout behind a green tick, and that
  **every timing in the table below is from August and cannot be refreshed from
  here.** The instruments that are left are the Liara panel's own logs and
  resource graphs, and the `Server-Timing` header on any response, which a
  person with a browser can read and this container cannot.

- **The `probe` job is the second opinion this repository spent three rounds
  without.** It runs on every push, cannot fail a run, and asks both hosts what
  they actually send: sizes refused-and-accepted compressed, the reply's own
  headers, and the timings. **Read it before optimising anything** — and read
  the block above first, because it has not been able to ask since 07 Sept.
  What it found the first time it ran:
  - **The server does compress** — gzip, HTTP/2, and vikyplus.ir and the Liara
    address answer identically, so nothing is sitting in front of either.
    1,047KB of stylesheet crossed as 154KB. Three rounds of cutting bytes had
    been done without knowing this.
  - **Measure the handshake apart from the server.** Its first version gave
    each file its own `curl` and reported ~1.1s for every one, a 12KB
    stylesheet included; that was DNS, TCP and TLS paid eleven times, because
    `time_starttransfer` counts from the start of the command. A browser opens
    one connection and keeps it. Everything is fetched down one reused
    connection now, and `wait` is one round trip plus the server's own work.
  - **The application takes about 915ms on the home page** — 1,080ms of wait
    where a static file on the same connection took 165ms — and 790ms on
    `/products`. That is on every load, cached assets or not, and it is the
    other half of «سایت کنده». No amount of cutting bytes touches it.
    `ReportServerTiming` puts `Server-Timing: app;dur=…, db;dur=…, dbq;…,
    php;dur=…;desc="opcache …"` on every response, and it has now been read.
    **The answer is that nothing is misconfigured and the machine is slow:**

    | | here | live | ratio |
    | --- | --- | --- | --- |
    | PHP on `/` | 35ms | 448–550ms | ~13–16× |
    | PHP on `/products` | 28ms | 328–436ms | ~12–15× |
    | PHP on `/cart` | 14ms | 200–268ms | ~15–19× |
    | one database query | 0.9ms | 9–11ms | ~11× |

    `opcache on, config cached, routes cached` — all three, so the cheap fix
    does not exist. **The ratio being the same on three pages of very
    different weight is the finding**: a slow code path would show a different
    ratio on each. It is the container's CPU, and the database's round trip.

    So the two levers are the **Liara plan** (the client's decision, and the
    only one that can halve this at a stroke — nothing in this repository can)
    and **doing less**: on this machine every query removed is worth 10ms and
    every millisecond of local PHP work is worth thirteen. The home page runs
    35 queries. **Do not re-derive any of this — re-run the probe.**
- **`netlify.toml` is not the deploy.** It publishes `download-version/` — the
  static design preview, which is a *copy* of the home page and has no PHP, no
  database and none of the catalogue pages. It is kept because the design is
  still argued on it and three scripts in `theme/` read from it. Publishing it
  is not shipping the shop, and a change that only reaches Netlify has not
  reached the client's site.
- **A deploy runs migrations. It does not re-seed.** `liara_pre_start.sh` runs
  `php artisan migrate --force` every time, but `php artisan catalogue:seed`
  seeds **only when the catalogue is empty** — deliberately, so a redeploy
  never puts a seeded price back over an edited one. Production has not been
  empty for weeks. So **editing `CatalogueSeeder` changes nothing on the live
  site**: it describes a fresh install, and production is not one. Anything
  seeded that later has to move — a brand's mark, a name, a slug — moves in a
  **migration**, or it ships green and changes nothing. This is silent in both
  directions: the tests pass (they migrate *and* seed a fresh database, so they
  see the new value) and the site keeps the old one. It has already cost a
  round: three brand marks were corrected in the seeder, the run went green,
  and the client photographed a live tile still wearing the template's mark
  with a broken image next to it. See
  `2026_08_16_070000_put_the_real_marks_on_the_brands.php`.

## Where things are

- `download-version/shoe-shop-rtl.html` — **generated**. Never edit it by hand;
  edit `theme/make-rtl-page.js` and re-run `node theme/make-rtl-page.js`.
- `download-version/assets/css/tweaks.css` — every deliberate deviation from
  the template, loaded last. One block per decision, with the reasoning and the
  measurements in the comment above it. **None of that prose is downloaded:**
  `sync-storefront-assets.js` and the Netlify build strip the comments out of
  every stylesheet on the way to the browser, keeping `/*!` licence blocks, and
  the source keeps every word. That is 650KB, and it is also what takes the
  base sheet's bought-from header out of a file the site hands to anybody who
  opens it.
- `theme/make-category-photos.js` — the category tiles. The photographs go
  in exactly as supplied: resize only, no crop, no cut-out.
- `theme/make-icon-fonts.js` — **the icon fonts *and their stylesheet*, cut to
  the icons this shop
  draws.** FontAwesome shipped 1,123KB across four woff2 files; the site paints
  27 glyphs, and the largest file (`fa-light-300`, 379KB) was being downloaded
  for exactly one of them — `--icon-font` is "Font Awesome 6 Pro", whose default
  weight is 300, so every `::before` in the base layer that did not name a
  weight pulled it. Subset to the 52 codepoints the templates and the two
  stylesheets can ask for: **1,123KB → 16KB.** This matters more than any
  stylesheet because **a woff2 is already compressed** — the CSS on this page
  is 1,505KB that goes over the wire as 215KB, while 379KB of font goes over as
  379KB. Originals kept beside them as `*.full.woff2`; the script always
  re-subsets from those, so running it twice cannot narrow a font twice.
  `IconFontTest` is the guard, and it is not optional: a subset font fails
  **silently** — add an icon to a template without re-running this and the
  class is styled, the element is there, and the glyph is a blank box, which
  `check-parity.js` cannot see because both pages ship the same subset. Needs
  `pip install fonttools brotlicffi` (plain `brotli` fails to decode these).
  Re-run it, then `sync-storefront-assets.js`, after adding any icon.
  **The same script now cuts `fontawesome.min.css` too — 454KB → 12.5KB.** It
  declared 3,312 icons for the 27 this shop draws, and 291KB of it was duotone,
  an effect with no font behind it in this bundle: every one of those rules
  draws an empty box by construction. The original is
  `fontawesome.full.min.css`, and it is not only the re-subsetting source —
  **it is the only copy of the class-to-codepoint table**, which is why
  `IconFontTest` reads it from there. Verified by rendering five pages at two
  widths against both stylesheets: ten pairs, all pixel-identical.
- `theme/make-photo-sizes.js` — **a phone-sized copy of every product
  photograph, and the manifest the site reads to offer both.** The shots are
  1400 wide because a 2x desktop draws one at 583 CSS pixels; a phone draws the
  same photograph at 267 and can show 534, so on the screen that complained
  about the site being slow two thirds of every photograph was resolution the
  device cannot render — and WebP is already compressed, so nothing downstream
  helps it. Resize only, same rule as the category tiles. `photo_srcset()` in
  `app/Support/pages.php` writes the `srcset`, and **its `sizes` string and the
  one in `theme/make-rtl-page.js` have to stay identical** or the two copies of
  the home page pick different files and `check-parity.js` reports every
  photograph as changed. `PhotoSizesTest` holds that, holds that the files the
  manifest names are on disk, and walks three pages failing on any photograph
  offered at one size only — which is how the best-sellers band and the
  gallery's thumbnails were caught still pulling the large one. The manifest is
  copied to `public/` by name, because only `storefront/` is deployed.
- `theme/make-product-photos.js` — **the client's own studio shots, cut to a
  width the site can draw: 14.9MB → 3.9MB across 42 files.** They arrive at
  2560 square, 0.6–1.1MB each, 3.4MB for one shoe; the largest box this shop
  has for a photograph is about 600 CSS pixels, so a 2x screen can use 1200 and
  1400 covers it. A JPEG is already compressed, so the server's gzip does
  nothing about the rest — the same reason the icon fonts mattered more than
  the stylesheets. Resize only, same rule as the category tiles and the app
  icon, and only ever downwards. **It rewrites in place and keeps no original**,
  unlike `make-icon-fonts.js`: a font is re-subset whenever an icon is added, a
  photograph is cut once, and `git checkout` is the undo. The width is a floor
  as well as a ceiling, so running it twice cannot re-encode a photograph twice.
  These live under `storefront/public/assets/img/product/` and not in
  `download-version/`, because only `storefront/` is deployed and the preview
  has no catalogue. `TheShopsOwnPhotographsTest` fails on any file wider than
  1400, wired to a product or not — the cost is paid when it is committed, and
  a set gets wired later without anybody looking again. It is **not** in
  `photo-sizes.json` yet, so a phone gets the 1400.
- **A set of photographs is put on a product by a migration, and the product is
  found by name.** `ReplacePhotos::run()` replaces rather than adds — new shots
  of a shoe are not more shots of it — and it *skips* a slug it cannot find,
  which it has to, since the catalogue in this repository is five sneakers and
  these migrations name the live shop's products. That makes a slug written
  from memory a **silent no-op**: green deploy, old photographs, no symptom
  until somebody opens the product. So `ReplacePhotos::theOneProductNamed()`
  takes the words that cannot be wrong instead, folds both sides with
  `fold_persian()` (the colour is «نقره ای» on one keyboard and «نقره‌ای» on
  another) and returns nothing rather than choosing between two matches.
  **The first photograph of every set is the side profile of one shoe** —
  «عکس اول در همه موردا باید این عکسی باشه که از این زاویس نه عکس دوتایی» —
  and it is pinned by md5, because measuring it was tried and did not survive
  (see the note on `LEADS`). Cutting a set re-encodes it, so the pins move with
  it; the script says so when it finishes.
- **The page loads three libraries, not eleven.** Eight of the template's
  scripts bind to markup that exists in none of the pages this shop serves —
  187KB and eight round trips — and they come off in `DEAD_LIBRARIES` in
  `theme/make-rtl-page.js`. The calls are still in `main.js` behind
  `if ($.fn.…)`, so restoring one `<script>` there is the whole of restoring a
  feature; **without those guards the first missing plugin throws and nothing
  after it in `main.js` runs**. `DeadLibrariesTest` fails, naming the script to
  put back, if any of their hooks (`.popup-video`, `.filter-active`,
  `data-bs-*`, …) ever returns to a template. jQuery, Swiper and GSAP stay.
- **A supplier's photograph that looks cut was cut before it arrived, and the
  only way to know is to ask the browser.** «چرا بعضی عکسا ناقص افتادن … جلوشون
  رفته بیرون» — the Samba and a wedding sandal, toe and heel flat against the
  tile's edges. The tile was the obvious suspect: `.vp-card-shot.is-supplied
  img` is `object-fit: cover`, which crops by definition. **It was not.**
  Chromium, pointed at the live listing, reported for every card: box 177×177,
  file 1280×1280 or 1500×1500, **100.0% of the file's width and 100.0% of its
  height on screen**. The site shows those photographs whole. The shoe leaves
  the frame in the supplier's own file, and no `object-fit` puts back pixels
  that are not there — the remedy is a new photograph, uploaded in
  `/admin/catalogue`.
  **Four measurements went wrong first, and each was wrong in a way worth
  knowing**, because nothing here can reach the live site (the proxy refuses
  vikyplus.ir, and WebFetch too) and every instrument was therefore indirect:
  (1) `file -b | grep -oE '[0-9]+x[0-9]+' | head -1` reads a JPEG's
  `density 1x1`, not its geometry — 33 of 40 files "measured" 1×1;
  (2) a crop of the client's own screenshot, taken too narrow, cut the shoe
  itself and looked like proof;
  (3) "is any border pixel far from the corner colour?" answers *yes, all four
  edges* for every studio shot, because the ground is a gradient;
  (4) a 40-file sample said "40 of 40 square" — and neither shoe being
  complained about was in it (one is 1918×1921).
  A runner **can** reach the site, which is what settled it: a temporary
  workflow on the working branch, running the same Playwright the rest of this
  repository measures with. Only the deploy job is gated on `main`, so a push
  to a working branch runs everything and ships nothing — that is the tool for
  any question whose answer is only on the live site. Delete the workflow
  afterwards; the ones used here are in this session's history and are not in
  `main`.
- `theme/make-css-subset.js` — **the three bought stylesheets, cut to the
  rules this shop can reach: 859KB → 108KB, and 116KB → 20KB on the wire.**
  The bundle is eleven demos in one download and this shop is one of them: of
  the base sheet's 4,757 rules 581 can ever match here, of Bootstrap's 2,337,
  171. The rest styles a coffee shop, a grocer, an electrician. That matters
  more than its size suggests, because **every byte of it is render-blocking**
  and the design gate holds the paint besides — the stylesheets are the first
  thing a visitor waits for. The untouched originals are in
  `theme/base-stylesheets/` and every cut is made from those, so running the
  script twice cannot narrow a sheet twice. **They are there and not beside the
  files they came from because `download-version/` is what Netlify publishes
  and the base sheet's first comment is the header naming where the base layer
  was bought** — the published copy of `style.rtl.css` has always had its
  comments taken out on the way, and an original sitting next to it would go up
  whole until somebody remembered to add its name to `netlify.toml`. The keep rule is deliberately the conservative one: a
  selector survives when every class and id it names appears **in markup or in
  a script that writes markup** — never in a stylesheet, which says only what a
  class *would* look like. Reading `tweaks.css` as a source kept 2,483 rules
  instead of 581, and the ones it kept were the demo furniture whose names are
  in `tweaks.css` precisely because that is where those sections are turned
  *off*. `RUNTIME_PREFIXES` is the one concession: Swiper builds its state
  classes by concatenation, so its bundle holds `backface-hidden` where the
  element gets `swiper-backface-hidden`.
  **`node theme/check-css-subset.js` is the guard and it is not optional** —
  it renders every page at four widths, plus the phone drawer, the search and
  the mini basket *opened*, against both the cut sheets and the full ones, and
  fails on a pixel. Nothing else here can see this failure: `check-parity.js`
  compares two copies of the same page, so a rule missing from both is a pair
  that matches. It has already caught two real ones — a `@keyframes` reached
  through `--animation-name` rather than `animation`, which left the hero's
  photograph and its badge at `opacity: 0`, and Swiper's runtime classes. It
  calibrates its own noise floor by rendering a third time, because the same
  sheets twice differ by up to 51 pixels on the home page.
  **A handful of pixels at delta 1 is that noise and not a finding — measure
  before chasing it.** Four runs in a row each flagged exactly one of the 390
  states (the phone drawer, the search, the mini basket — all the same page
  with a different overlay) at 4–6 pixels, and never the same one twice; the
  floor coming out one pixel lower is all that decided which. Rendering the
  home page at 390 six times *with no change at all* settles it: two of those
  identical renders differ by **6 pixels at 22,623, delta 1** — byte for byte
  the signature the checker had been reporting — while others differ by 10,207,
  because the hero's carousel is at a different frame. So: a diff in the
  thousands is the carousel, a diff of single digits at delta 1 is the
  rasteriser, and **a missing rule is neither** — it moves layout or colour
  over an area, which is what both of the real ones did.
  **There was a third shape and it was a clock.** The daily deal counts down
  in *text*, so the cut run and the full run — seconds apart — drew different
  digits: 239 differing pixels at 390 and 346 at 1920, every one of them
  inside the seconds box, at **delta 239**, because it is black type on white.
  That is none of the three above and it reads exactly like a real finding,
  which is what it cost to identify. `page.clock.setFixedTime` now pins the
  instant both runs draw, and the two home pages come back identical.
  It is **not** the same as freezing motion, which this checker must not do to
  a page shot: an animation that never runs because its `@keyframes` was
  dropped is the fault the whole check exists for, and it is one of the two it
  has caught. Anything else on this page that prints the time will need the
  same treatment, and will look like a missing rule until it gets it.
  `CssSubsetTest` is the CI half: `subset.json` records the fingerprint of the
  vocabulary the cut was made from, and the test rebuilds it in PHP. **A new
  class in a template fails it; rewording a Persian sentence does not.** Re-run
  the script, then `check-css-subset.js`, then `sync-storefront-assets.js`.
- `theme/make-favicons.js` — the whole icon set, `favicon.ico`, `manifest.json`
  and `browserconfig.xml`, all from **`assets/img/vikyplus-appicon-1024.png`**.
  Same rule as the category photographs: resize only. Re-run it if the mark ever
  changes. **Two sources, deliberately:** the 208px `vikyplus-appicon.png` is
  also the logo in the header, the footer and the phone drawer, so it is left
  alone — changing it changes the visible site and breaks parity. The 1024 is
  the same mark at the resolution the client later supplied, framed identically
  (the gem is 59.62% of the canvas in both), and Android's required 512px icon
  is resized from it rather than upscaled from 208.
- **The shop is installable on a telephone, and three separate things make it
  so**: `start_url` in the manifest, a 512px icon (plus a `maskable` one so the
  launcher does not draw a white box), and `public/sw.js` registered from the
  page. Miss any one and Chrome will not offer «نصب برنامه» — it mints a
  throwaway APK instead, which Google Play Protect blocks with «built for an
  older version of Android». That is what the client photographed.
  **`sw.js` caches nothing and must not start**: this site's whole appearance
  is one stylesheet, and a cache-first worker would make «قالب قبلی» permanent
  and unfixable by deploying. `InstallableTest` holds all of it, including that
  the worker stores nothing.
  The shop's mark appears in three places (header, footer, phone drawer) and all
  three are the same lockup — see HANDOFF.md before adjusting any of them.
- `storefront/resources/views/` — the Laravel app renders the same page, and
  six of its bands come out of the database. The six under `home/` and
  `partials/mobile-menu.blade.php` are hand-owned; the rest of `partials/` is
  **generated** — never hand-edit
  those, run `node theme/make-blade.js` after a markup change and
  `node theme/sync-storefront-assets.js` after a `tweaks.css` or photograph
  change. `make-blade.js` prints which files it left alone.
  Serve it with `cd storefront && php artisan serve --port=8812`, after
  `php artisan migrate --seed`.
- `node theme/check-parity.js` — renders the preview page and the Laravel page
  at four widths and counts the pixels that differ. **Zero is the expected
  answer.** Run it after changing either side; it is the only thing that
  notices when the two copies of this page come apart. It compares the *home*
  page only — the catalogue pages below exist in Laravel and nowhere else, and
  nothing checks their pixels.
- The storefront is more than that one page now. `/products`, `/products/{slug}`,
  `/categories/{slug}` and `/search` are Blade written by hand under
  `resources/views/shop/`, in the home page's own materials — the pane is
  `.vp-best-panel`'s and a product card is the stepped sale's `.vp-deal`. If
  either of those changes, these change with it.
- **Price and stock belong to a branch, not to a variant.** `variants` has no
  price column; `branch_offers` and `branch_inventory` do, and every read goes
  through the branch bound for the request. `$variant->offer`, `$variant->stock`
  and `$product->offerHere()` are the way in. A query with no branch bound
  returns nothing rather than everything, on purpose.
  `php artisan branch:open <slug> <name> --markup= --stock=` opens a franchise
  at `/<slug>` with the central catalogue at its own prices.
- **A shipping method's `price` is not what it charges.** «پس‌کرایه» means the
  carrier collects their own tariff at the door, so the shop takes nothing and
  `orders.shipping_total` is 0 — but the parcel is not free, and the order still
  points at the method so whoever packs it knows to send it collect. That is
  `shipping_methods.charge` (`prepaid`/`collect`), and
  `ShippingMethod::costAtCheckout()` is the only thing that may decide what an
  order is charged. Read through it, never off `price`: the two differ for
  exactly the methods where being wrong means charging somebody twice or not at
  all. The choice is **required** at checkout, the money lands in
  `orders.shipping_total` and the kind in `orders.shipping_method_id`, and
  `Order::shippingLabel()` takes one from each — so repricing a method from
  `/admin/fulfilment` never restates an invoice already issued. The basket
  quotes no delivery figure at all any more; it cannot know one.
  `ShippingMethod::DEFAULTS` is what a new branch opens with.
- **⛔ A size taken off the shop stayed on the shop, and only the checkout said
  so.** «من دیروز این بوتو اد کردم الان تو فروشگاه میاد بالا ولی اون ارور
  بالارو میده» — a photograph of the basket holding «بوت زنانه نیم ساق کشی دو
  متریال» at ۳٬۹۸۰٬۰۰۰ تومان, with a total under it, an «ادامه» button, and
  «… در این شعبه فروخته نمی‌شود» across the top of the same screen. Four things
  this application drew about one line in one request.
  **Two switches take a size off the shop, and there were two answers to what
  they mean.** `PlaceOrder` read `variants.status` *and* `branch_offers.status`
  inside its transaction; `Sellers` — which the product page's chips, the
  basket's price, the basket's total and the basket's own «دیگر فروخته نمی‌شود»
  mark all go through — read neither for the branch's own offer. So the shop
  went on offering, pricing and adding up a size it had already decided to
  refuse, and the customer met the refusal on the far side of the address form.
  Measured from a runner against the live page, 2026-09-22: size ۴ of
  `/products/bot-znanh-nym-sak-kshy-do-mtryal` was still a **selectable chip**
  (`radio 690`) with `InStock` in its JSON-LD, so the price row and the shelf
  were both live and the column refusing it was `variants.status` — «بازنشسته
  کن» on the product screen, which had taken that size off nothing at all.
  `Sellers::offerFor()` now answers null for a seller who is not offering it,
  `availableFrom()` answers 0, and `forMany()` asks `Variant::isSellable()`
  instead of the offer's status alone. **Listing and stock stay two separate
  questions**: a size the branch still sells and has run out of keeps its price
  and is told «فقط ۰ عدد موجود است», and its shoe stays in the listing —
  «نمیشه کفشی که موجودیش ۰ هست بیاد تو لیست فقط موجودی بزنه ۰؟». That is why
  `isListed()` exists beside `isSellable()` and why `offerFor()` does not ask
  about stock; folding the two together is this same fault pointed backwards,
  and `ADelistedSizeNeverReachesTheCheckoutTest` holds both directions.
  **Nothing here could see it.** `CheckoutTest` covers the refusal and is
  right; `check-parity.js` counts pixels on a healthy catalogue; and the
  panel's own screen said «فعال» either way — its وضعیت cell showed
  `variants.status` and not the price row's, so a size switched off on
  `/admin/pricing` was drawn exactly like one on sale, price box and all. It
  carries «قیمت غیرفعال» beside the badge now.
- **Stock only ever moves in two places**: `PlaceOrder` reserves it and
  `SettleOrder` sells or releases it, both under `FOR UPDATE`. Anything else
  that writes `branch_inventory` is a bug waiting to be an oversell. Every
  movement is also a row in `inventory_movements`, so a shelf can explain
  itself.
- **Every sign-in to the panel puts a text message on the owner's phone.**
  `TellTheOwnerSomebodySignedIn`, on Laravel's `Login` event rather than in
  `SessionController` — a remember-me cookie signs somebody in with no form
  posted, so a listener on the controller would miss exactly the arrival nobody
  watched happen. **Filtered to the `web` guard**: shoppers are `customer` and
  there are meant to be thousands of them. The number is
  `services.sms.alert_to` (`SMS_ALERT_TO`), and setting it to nothing switches
  the feature off from the Liara panel with no deploy. It is wrapped in
  `try/catch` on purpose — the `Sender` contract forbids throwing for an
  ordinary refusal, but a timeout is not one, and a panel nobody can reach
  because an SMS gateway is down is a worse outage than a missing notification.
  `SignInAlertTest` holds the cases that matter: a refused password sends
  nothing, a shopper sends nothing, and a sender that throws still signs the
  user in.
- **«مالک شرکت» is `Role::OWNER`, and it answers yes to everything.**
  `Role::FULL_ACCESS` is the one list of roles that do — `super-admin` and
  `owner` — read by both `Role::grants()` and `User::isSuperAdmin()`. Two lists
  of god-roles is how one of them gets missed when a permission is added. They
  are two slugs and not one because they are two *titles*: renaming
  `super-admin` would have relabelled everybody already holding it. Granted by
  `php artisan staff:invite <email> "<name>" --role=owner`, never by a form.
- **Only the owner may set a password**, at `/admin/passwords`.
  «فقط مدیر شرکت باید بتونه رمز عوض کنه حتی رمز ادمینهارو» — so the gate is
  `platform.password.manage`, which **no role's permission list contains**.
  That is the design, not an oversight: the two titles in `Role::FULL_ACCESS`
  answer yes to every permission by their own rule, so they hold it without a
  row, and `admin` — which has the catalogue, the orders and the refunds — is
  refused because nothing says otherwise. It sits in the **platform** route
  group with no tenant resolved: an account is not a branch's property, and the
  owner must be able to set the password of somebody at a shop they have never
  visited. Changing a password rotates the target's remember-token, so their
  old browsers lose the account too. The form asks for the **actor's own**
  password, because nobody can know somebody else's and an unlocked laptop
  would otherwise be every account in the shop. `StaffPasswordTest` is mostly
  refusals, which is the specification here.
- **Two sign-ins, two guards.** Staff are `web` at `/admin/login`; shoppers are
  `customer` at `/account/enter`. Every staff route says `auth:web` explicitly —
  the bare `auth` means "whichever guard is default", which is a runtime value.
  **The shopper's sign-in is the number first, then a password or a code.**
  «ورود با رمز باشه، ورود با کد یکبار مصرف هم یه آپشن باشه چون اصلا ممکنه اون
  شماره اون لحظه در دسترس شخص نباشه که کد بیاد» — so a number with a password is
  asked for it (and **no SMS is sent**), a number without one is sent a code
  straight away, and the password step carries «ورود با کد یکبار مصرف» for when
  the telephone is not in the room. **A password is only ever set behind a
  code**: on the code step for a number that has none, or on `/account` behind
  the old one. That is not ceremony — checkout has always created `customers`
  rows keyed on a phone number, a phone number is not a secret, and letting
  anybody set a password on one of those rows would hand over a stranger's order
  history. There is no registration form; the code step is it. The password has
  **no minimum length**, at the client's explicit instruction, so the throttles
  on `/account/password` and `/account/verify` are most of what stands against
  guessing. See `AccountController` and `LoginCode`.
- **`/account` is three panels — who you are, the orders, the settings** — and
  it is `.vp-acct-*` throughout, laid out for 390 first. It was a heading, three
  gold words and a grey box until «این چه حساب کاربری داغونیه» arrived; HANDOFF
  has the rebuild. **The only thing editable on it is the name.** `POST
  /account/profile` takes the name and nothing else: the number is the
  credential, the thing a code is sent to and the key every order is written
  against, so a form that could change it would be an account takeover with no
  code involved. The status chips are `.vp-adm-badge`'s five tones, quoted, so
  one order is one colour to the shopper and to the shop.
- **The code is a credential and is stored hashed**, good once, for two minutes,
  for five guesses; the number it was sent to lives in the *session*, never in
  the form, or a code could be verified against a number of the sender's
  choosing. **The SMS goes nowhere yet**: `config('services.sms.driver')` is
  `log`, and `SmsServiceProvider` **throws at boot** if that is still true in
  production, so the shop cannot go live silently swallowing its own sign-in
  codes. Going live is a provider account, `SMS_KEY`, a service line and an
  approved pattern, plus a `Sender` implementation registered in that provider's
  `DRIVERS` map — the interface is one method. **Melipayamak is already written**
  in four doors, and picking the wrong one wastes an evening. Two axes: which
  host the account's key belongs to, and whether the line is the shop's own.
  **⛔ Measured on the live app 2026-09-27 (Liara API, names only): the
  driver is `melipayamak`** — the console host's pattern door — with
  `SMS_PATTERN`, `SMS_PATTERN_ALERT`, `SMS_USER` and `SMS_FROM` set and no
  `SMS_PATTERN_REPLY`.
  **⛔ And `SMS_PATTERN`'s key has a trailing space on the live app**, read
  back from the Liara API on 2026-10-04 as `'SMS_PATTERN '`. A key is matched
  exactly, so `env('SMS_PATTERN')` sees nothing and the sign-in code's pattern
  is, as far as this application is concerned, unset — while the panel shows a
  variable that looks set. Nothing here can see it: the suite sets its own
  config, and a pattern that is missing fails at the provider, which `Sender`
  swallows on purpose. **Quote the keys when listing them** — an unquoted
  listing is where this hid. The sentence below said otherwise and cost a round:
  read the app's settings before reasoning about which door is live.
  **This shop was once written up as `melipayamak.panel.simple`** — the older
  `rest.payamak-panel.com` host, `SMS_USER` plus the key standing in for the
  password, its own line in `SMS_FROM`, free text, **no pattern**. The key on
  the panel's «تنظیمات وبسرویس» page is a *panel* key, which its own help text
  says outright («به جای رمز عبور در پارامتر Password»); posted to the console
  host it answers HTTP 400 «کلید کنسول معتبر نیست», a message about a key whose
  fix is a host. The others: `melipayamak.simple` (console host, own line),
  `melipayamak` and `melipayamak.panel` (shared «۹۹۹۹» line, and both need
  `SMS_PATTERN` — a provider will not carry unapproved transactional text on a
  line it lends to hundreds of senders, and getting one approved is the slow
  half of connecting).
  Connecting is `SMS_*` variables in the Liara panel and no code at all.
  **`php artisan sms:test 09xxxxxxxxx` is how anybody finds out whether it
  worked**: `Sender` swallows a provider's refusal on purpose — a 500 in front
  of a shopper is worse than a message that did not arrive — so a wrong key and
  a message still in flight look identical from the outside, and without this
  command the only test is signing a real customer in and hoping.
- **An order sends six text messages, each switched on by its own pattern id.**
  2026-11-15, from the patterns the shop had approved at Melipayamak:
  `SMS_PATTERN_RESERVED`, `_NEW_ORDER` (to `SMS_ALERT_TO`, values: name,
  **the customer's phone**, Toman), `_SHIPPED`, `_CANCELLED`, `_PAID` (the
  gateway's `ref_id`, else the order number) and `_WELCOME` (on registration
  only). Unset is off, silently. The sentences and the order of each one's
  values are `App\Support\Sms\Messages::TEXTS`; they fire from
  `App\Observers\OrderMessages` on the model, after commit and after the
  response, because an order reaches «paid» through four doors. A lapse is
  not a cancel and sends nothing; demo orders send nothing.
  **The approved reservation pattern says «۱ ساعت», so the hold is an hour**
  — the client first chose to keep fifteen minutes, then the same day
  «همون یه ساعت باشه», and `ExpireUnpaidOrders::MINUTES` went to 60 to
  match the message rather than the message being reworded. The two move
  together or every customer is told a deadline the shop does not keep;
  `OrderMessagesTest` asserts the pair.
  **Measured 2026-11-10 from a runner:** the live key is a valid *console* key
  (credit call answered «عملیات موفق»), it is refused on the panel host
  (`UserNameAndPasswordFailed`) — so the support desk's `SendByBaseNumber2`
  needs the panel password and is not needed — and **`SMS_PATTERN` is three
  digits long** where every bodyId this account has is six. That is the
  first suspect for «no sign-in code arrives».
  **From 2026-11-17 the pattern ids live in `config/services.php` as
  defaults**, read off the client's own screenshot of Melipayamak's «وبسرویس
  خدماتی (الگو)» list: code 430832, welcome 430837, reserved 482485, paid
  430844, new order 430883, shipped 430856, cancelled 430850, and the panel
  sign-in alert as **two one-blank patterns** — owner 524812 («مالک شرکت {0}
  وارد پنل…») and everybody else 524848 («مدیر داخلی شرکت {0} …») — where
  the listener used to send three values into one. **The code's id is read
  from `SMS_PATTERN_CODE` and `SMS_PATTERN` is no longer read at all**, so
  the wrong three-digit value on Liara stops mattering without anybody
  touching the panel. A variable set on Liara still overrides its default;
  set to nothing it switches that message off. phpunit.xml empties the six
  order/welcome ids so a test sends one only where it is the subject.
- **The card gateway is ZarinPal and connecting it is two variables, not code.**
  `PAYMENT_DRIVER=zarinpal` and `ZARINPAL_MERCHANT_ID` on the Liara app;
  `App\Support\Payments\ZarinPal` speaks v4, sends `currency: IRR` on every
  call, and `verify()` server-to-server is the only thing that may declare a
  payment good. `at-the-door` stays the default so a shop with the variables
  unset still runs — but **the shop no longer offers paying at the door**
  («پرداخت در محل از وبسایت حذف بشه»), so that driver now means «no online
  payment configured» and the order page says so.
  **ZarinPal checks the callback's domain, and every domain a shopper can
  arrive on must be registered on the terminal.** `vikyplus.ir` and
  `www.vikyplus.ir` are two domains to them; an unregistered one is refused
  with `-14`, which is half the customers failing and nothing going red. The
  callback a customer gets is built from the host they are on — not from
  `APP_URL`, which only the console has to fall back on.
  **`php artisan payment:test` is how anybody finds out why a gateway refuses.**
  «درگاه پرداخت درخواست را نپذیرفت» is one sentence for a dozen causes, and the
  gateway's own reason lands on a `payments` row and in a log nobody reads from
  a telephone. The command asks ZarinPal the same question a real payment asks,
  writes nothing, and prints the six things the next question needs: the host
  (a live id on the sandbox is refused exactly like a wrong one), whether the
  config is cached, the merchant id's shape and its two ends, the callback URL,
  this server's outbound IP (an allow-list refuses everything as «Invalid
  merchant_id»), and the answer verbatim — now for **both** gateways in one
  run, since «پرداخت کار نمی‌کند» never says which of them.
- **اسنپ‌پی is the second gateway, and it sits beside زرین‌پال rather than
  instead of it.** `PAYMENT_INSTALMENTS=snapppay` plus four credentials
  (`SNAPPPAY_CLIENT_ID`, `SNAPPPAY_CLIENT_SECRET`, `SNAPPPAY_USERNAME`,
  `SNAPPPAY_PASSWORD`) and the host from their integration document in
  `SNAPPPAY_BASE_URL`. Two variables and not one list, because a card gateway
  and a lender are not interchangeable: `PAYMENT_DRIVER` is still the card, and
  `Gateway::class` still resolves to it, so everything written when there was
  one gateway means what it meant. `Gateways` is the registry the order page,
  the pay route and `PlaceOrder` now ask, and the order page draws **one button
  per gateway**, the card first.
  **It is not a card payment and four things follow from that**, every one of
  them a way to be wrong while looking right:
  - **It lends against goods, so it wants the basket**, and SnappPay have
    since stated the arithmetic they check it with, verbatim:

        totalAmount = count × item amount + shipment (if not included)
                                          + tax      (if not included)
        amount      = Σ totalAmount − (discountAmount + externalSourceAmount)

    Three things fall out of it. **`amount` on a line is the unit price and
    `count` is how many** — the two readings give the same number for an order
    of one item and differ only where somebody bought two of a shoe, so the
    mistake would have looked correct until the first customer bought a pair.
    **Both flags, `isShipmentIncluded` and `isTaxIncluded`, are always
    true** — SnappPay's own instruction after reviewing the recorded test
    purchase on 2026-10-06 («همیشه true ارسال بفرمایید»). This shop used to
    send false, reading the flags as describing the item lines; they describe
    the cart's `totalAmount`, which always carries the delivery here, and the
    figures beside them did not change. Their instruction is the
    specification, and the false-reading is not to be brought back. And this
    shop stores
    `grand_total = subtotal − discount + shipping`, so the cart total is the
    basket *before* the discount. A basket that does not add up is refused
    with a validation code that names no number, which is why
    `assertTheSumIsRight()` logs both sides — and why the refusal lands when
    the payment is opened, before anybody is sent anywhere.
  - **Verify is not the end — settle is.** «SnappPay reverts a payment that is
    verified but never settled»: the shopper's credit unwinds, the shop is paid
    nothing, and the order would be sitting there marked paid. So `verify()`
    does both in one breath, settle is retried once, and only its success
    returns a receipt. **Never split them across two requests of a customer's**
    — the second request may never arrive.
  - **The shop chooses the handle, and SnappPay POSTs the customer back.**
    ZarinPal mints an authority and returns with it in a GET's query string;
    SnappPay takes a `transactionId` from this side and **posts a form** to the
    return address — «نتیجه تراکنش کاربر به صورت POST یک فرم … به آن آدرس
    ارسال گردد» — carrying `transactionId`, `state` (OK/FAILED) and `amount`.
    So `authority` holds that id for both gateways, their own `paymentToken`
    goes in `payments.gateway_token`, and `/checkout/callback/{gateway}` is
    registered twice, GET and POST, with the POST excused CSRF in
    `bootstrap/app.php` the way ترب's feed is. `/checkout/callback` with
    nothing after it is still ZarinPal's and must stay that way: a payment
    opened before a deploy comes home to it.
    **The id is ten characters with a letter in them** — «تراکنش آیدی باید بین
    ۵ تا ۱۰ رقم باشد، برای موارد ۱۰ رقم به بالا حتماً از یک حرف در آن استفاده
    شود» — and it is the payment row's own id, padded, so uniqueness is a fact
    rather than a hope. Guessable, and that costs nothing: the return is a
    claim, `verify()` is the proof.
  - **Verify once, then settle, and recover by asking rather than repeating.**
    The document sets a thirty-second timeout on `verify` and says what to do
    when it expires or refuses: call `status` and read it. `VERIFY` means the
    call worked and only the answer was lost; `PENDING` means ask again once;
    `SETTLE` means a previous pass already finished. Settle recovers the same
    way, and that is the expensive direction — a payment verified and never
    settled is reverted, so a lost settle answer must never be read as "not
    paid". **Verify is called once per purchase however many times the return
    is hit**, which is why `PaymentController` now stops on a payment that is
    already failed or cancelled, not only on a paid one.
  - **Four more things the document settled that guesswork had wrong**, all of
    them found by reading it against the code on 14 Sept: the access token is
    **not cached** («لازم است که access token در حافظه کش نشود») and is minted
    per call; `commissionType` defaults to **100**, not 1; a cart item's `id`
    is a number; and `paymentMethodTypeDto` does not exist — the field is
    `forcedPaymentMethodTypes`, it is optional, it must be enabled per
    merchant, and its only effect is to *narrow* what a shopper may use, so
    this shop sends neither.
  - **Nothing reaches SnappPay from an IP they have not whitelisted**, the
    token call included: «تنها درخواست‌هایی پردازش می‌شوند که فرستندهٔ آن‌ها را
    از قبل بشناسیم». The address to send them is what
    `https://whatisip.snapppay.ir/whatis/ip` reports **from the deployed
    container**, which is what `payment:test` now asks first, and on
    2026-09-14 that was **185.208.181.162** — the Liara app's outgoing
    address, which SnappPay's support desk confirmed whitelisted the same
    afternoon («وایت شد») for staging and production both. The shop had been
    a SnappPay merchant on its previous site; the account carried over and the
    **server did not**, which is the whole reason this had to be asked for
    again.
    **Asking for that address is a real network call, and it caught a test
    out.** `Http::fake([...])` does **not** fake a URL that is not in the
    list — Laravel hands an unmatched one to the real handler — and
    `outboundIp()` asks اسنپ‌پی's service before ipify. Only ipify was
    stubbed, so `PaymentTestCommandTest` dialled out from inside the suite:
    green on this container, whose proxy refuses the host and whose refusal
    `outboundIp()` catches, and **red on a GitHub runner**, which reaches it
    and printed the runner's own address instead of the stub's. Run #792, one
    failure out of 1,008, with the code identical on both sides. The two
    stubs now answer **different addresses** on purpose, so the assertion can
    only pass if the first service was the one asked. `preventStrayRequests()`
    cannot see this one: `outboundIp()` catches `Throwable`, so a refused
    stray looks exactly like a refused proxy.
    **It is a silent single point of failure.** If Liara ever moves the app and
    that address changes, every SnappPay call answers `Access Denied`, the
    instalment button quietly stops appearing, and nothing goes red: the card
    gateway is untouched, the suite is green, and the site looks well.
    `payment:test` is the one thing that says so in a sentence.
    **⛔ IT HAS ALREADY MOVED. Measured on the live container 2026-10-04: the
    outgoing address is now `62.60.220.6`, not the 185.x above.** SnappPay's
    **staging** host accepts it — the token call answered
    `{"successful":true,…}` on that run, which is the whole proof that the four
    credentials and the sender are all recognised — so either staging does not
    enforce the list or the new address was added. **Production is a separate
    list and has not been measured**, so before the gateway goes live
    `62.60.220.6` has to be confirmed whitelisted there, by asking them. The
    185.x is kept above because it is the record of what was asked for on
    14 Sept and of why; it is not the current address and must not be sent
    anywhere as one. Re-read it from `payment:test` rather than from here —
    this line will go stale the same way.
    The `returnURL`'s **domain** is whitelisted separately, and `vikyplus.ir`
    and `www.vikyplus.ir` are two domains to them — the same trap as ZarinPal's
    `-14`, written down this time.
  - **Whether instalments are offered is `eligible`'s answer, and the button's
    own words are its answer too.** There is no `SNAPPPAY_MIN`/`SNAPPPAY_MAX`
    any more and there must not be: the range is dynamic, differs between
    staging and production, and «از هر گونه پیاده‌سازی دستی در سمت خود خودداری
    فرمایید». What it returns is `eligible`, a **title** and a **description**
    — «۴ قسط ماهیانه ۶۲۷٬۰۰۰ تومان (بدون کارمزد)» — and both lines are printed
    unchanged, which is also why nothing here computes an instalment figure.
    **It is asked after the page is drawn, not during it.** `GET
    /orders/{order}/instalments` (`InstalmentsController`, behind the same
    session proof as the pay route, because the amount is the thing being
    asked about) answers the page's own script, which fills the two lines and
    unhides the form. The order page costs about 1.4s on the live machine
    before anything of SnappPay's is added, and a round trip to Tehran inside
    its render would be paid by every shopper looking at an order. A browser
    that never asks simply sees the card button.
    **The component is theirs and not this site's** — بند ۸-۹ obliges it — so
    it is the one pressable here that is not the gold gradient: their logo at
    40px above 576 and 32px below (two files, because the small one is redrawn
    rather than scaled — 4,503 of 49,152 bytes differ in the same box), 16px
    and 12px gaps, grey type at 15.9:1 and 5.3:1 on white, which is the
    contrast rule their guideline points at. Measured 320 to 1920: no sideways
    scroll, and at 320 the description takes a second line inside the box
    rather than spilling out of it. `resources/views/shop/pay/` is one partial
    per gateway, picked by driver name with a default — the third gateway
    either brings a guideline or falls through.
  Amounts go in **Rial and there is no currency field**, so unlike ZarinPal
  nothing on either side would notice a Toman figure — it would simply be a
  bill one tenth the size, and every log would look normal. `SnappPayTest` is
  the guard for all of it, and its fixture buys **two** of one shoe on purpose.
  **The official API document (REST, v2.1) arrived on 14 Sept and this was read
  against it**, which is where every correction above came from. What it also
  lists is what SnappPay certify before giving production access, and all of it
  is now here — `revert` is the one service the document says need not be.
- **ترب‌پی is the third gateway and the second lender** (2026-10-31), from
  «مستندات درگاه خرید اعتباری (CPG) ترب‌پی» v1.3.31. `PAYMENT_INSTALMENTS` is
  now a **comma list** — `snapppay,torobpay`, drawn in that order after the
  card; a single name still means what it did — plus `TOROBPAY_CLIENT_ID`,
  `_CLIENT_SECRET`, `_USERNAME`, `_PASSWORD` (and `TOROBPAY_BASE_URL`, default
  `https://cpg.torobpay.com`). `App\Support\Payments\TorobPay` is its own class
  and **not** a subclass of `SnappPay`: same paths and lifecycle, but the token
  call is JSON behind Basic, opening needs `paymentMethodTypeDto: ONLINE_CREDIT`
  plus the checkout's address/postal code/city/province/name/registration
  phone, ids are strings, `commissionType` is 0, refusals are
  `error.{code,message,user_message}`, a **discounted order cannot be updated**
  (1016 — refused in `refusesUpdate()` before the shelf moves), and a cancelled
  order's status reads `REVERT`. **Every caller now asks the payment's own
  gateway through the `Lender` interface** — `$gateways->named($payment->gateway)
  instanceof Lender` — never `named('snapppay')`: with two lenders, asking the
  first one configured cancels a ترب‌پی order at اسنپ‌پی. The button reuses the
  `.vp-snapp` card **without a logo** until ترب‌پی supply the file; the shared
  `shop/pay/ask-lender` script asks `/orders/{order}/instalments/{gateway}`.
  Province, city and postal code are optional at this shop's checkout and
  required by their document, so an order without them sends empty strings —
  if their staging refuses that (1003), those three fields have to become
  required at checkout. `TorobPayTest` holds all of it.
- **The shop has a partial return now, and only اسنپ‌پی orders have it.** It is
  the first anywhere in this application: `admin/OrderController` used to say
  in its own docblock that there is «no refund and no return anywhere in the
  schema, and a button that pretended otherwise would be worse than its
  absence». What put one here is their `update` service, required of every
  multi-item merchant, and it is how a shopper who posts one shoe back stops
  paying instalments on it (بند ۸-۱۰: twenty-four hours, systematically).
  A card order still cancels whole, at the client's decision — reversing part
  of a ZarinPal payment is a conversation with ZarinPal this shop does not
  have, and taking stock back without moving money is that pretence.
  Five things to know before touching it:
  - **`order_items.returned_quantity` sits beside `quantity` and never
    replaces it.** The line is a receipt; a return is a second fact, not a
    correction of the first. It also keeps the table's CHECK true —
    `line_total = unit_price * quantity` — where editing the quantity would
    mean restating an invoice's four numbers to record one event.
  - **`AfterReturns` is the only place that decides what is still owed**, and
    the discount comes off **in proportion**, at the client's decision: send
    back a 500,000 shoe from a 2,000,000 basket with 200,000 off and 450,000
    goes back. The alternative — the whole line, discount untouched — grows the
    discount against a shrinking basket until it exceeds it. **Delivery is
    never returned**: the parcel was carried.
  - **`SettleOrder::returned()` is where the stock moves**, because that file
    and `PlaceOrder` are still the only two that may write `branch_inventory`.
    A partial return is a third *reason*, not a third writer. **A vendor's line
    is refused** — its `ledger_entries` credit would have to be part-reversed
    on a rounding rule nobody has agreed — and those orders can still be
    cancelled whole, which reverses it exactly as it was written.
  - **SnappPay is told before this side moves on a cancel, and after it on a
    return.** Not an inconsistency: a cancel they refuse must leave the shop
    untouched, while an update can only be sent once the basket it describes
    exists. The failure each way is chosen — a refused cancel changes nothing;
    a refused update leaves the shop believing less is owed than the shopper is
    paying, and that one says so on the screen with the transaction id in it
    and shouts in the log.
  - **Neither happens on the press, and a `confirm()` is not what makes that
    true.** «حتما هنگام بروزرسانی تأیید دو مرحله‌ای در پنل ادمین داشته باشید»
    — so both forms post to `admin/instalment-confirm.blade.php`, which prints
    what is about to be sent (the lines, the units, what the shopper will owe
    afterwards, the transaction id) and carries the only button that reaches
    SnappPay. **Two posts, not two dialogs**: the `confirm()` that was there
    on its own is one dialog, and on a browser with JavaScript off it is none
    — which is not a thing to rest an irreversible call on. It is still on the
    button, saying a review comes next. The screen's numbers come from
    `AfterReturns`, which is also what builds the basket that goes, so what is
    read there cannot be a second arithmetic that disagrees.
  - **⛔ Thirty seconds between updates, and nothing could have honoured it.**
    «حتما هم بین هر آپدیت حداقل باید ۳۰ ثانیه صبر کنید» is the only rule of
    theirs about *time*, and until 22 Sept nothing in this application knew
    when the last update went: two مرجوعی rows typed seconds apart sent two
    updates seconds apart, and which basket they end up holding is then a race
    rather than a decision. `payments.gateway_updated_at` is the record,
    `SnappPay::UPDATE_GAP` is the number and
    `SnappPay::secondsUntilAnotherUpdate()` is the question.
    Three things about it, each one a way to get it wrong:
    **it is stamped on the attempt and not on the success**, because the rule
    spaces the calls — a request that timed out was still made, and retrying it
    a second later is exactly what is forbidden; **`ReturnsController` asks it
    before `SettleOrder::returned()` moves anything**, since refusing after the
    shelf has moved leaves the shop believing less is owed than the shopper is
    paying, which is the one direction that whole class is arranged to avoid
    (`SnappPay::update()` asks again as its own last word, unreachable from the
    screen and kept for the same reason `PlaceOrder` repeats its status checks
    inside the transaction); and **the order screen draws the remaining
    seconds** beside a disabled button, because a rule the panel keeps to
    itself is one a member of staff discovers by filling in a form.
  The **transaction id** is on the panel's order screen, searchable in the
  orders list (`orWhereHas('payments', …)` on the folded `authority`) and
  printed to the shopper on their own order page. All three are required, and
  the reason is the same each time: it is the one number this shop, the shopper
  and their lender all hold.
- **The content pages are `/about`, `/contact`, `/size-guide`, `/faq`, `/terms`
  and `/privacy`** — `PageController`, one view each under `resources/views/pages/`,
  copy and no database. They exist because the footer had been linking to them
  since the template arrived: `page_url()` resolves an unmapped filename to `'#'`,
  and **21 of the footer's 47 links were one**. `ContentPagesTest` counts that
  failure directly, so adding a footer item for a page nobody built fails the
  suite rather than shipping a link that goes nowhere. Everything the pages
  state is read off the application — the FAQ quotes `storefront.checkout`'s own
  delivery charge, the cancellation answer is `Order::isCancellable()` in words.
  **The legal text on `/terms` and `/privacy` is a draft nobody qualified has
  read.** It is accurate about the software; that is not the same thing.
- **`/sitemap.xml` and `/robots.txt` are the shop's side of being found, and
  both are served by the application.** An aggregator refused the shop over the
  first — «سایت مپ پیدا نشد» — and the second is most of why: `public/robots.txt`
  was a static two-line file that named no sitemap at all, so a crawler either
  guessed `/sitemap.xml` and got the 404 page or gave up. **That static file is
  deleted, and it has to stay deleted**: the web server answers anything it
  finds on disk before Laravel sees the request, so putting it back takes
  `RobotsController` out of service and silently restores the state the
  aggregator refused. `RobotsAndSitemapTest` asserts its absence for that
  reason. Neither file can be static, because two things in them are only known
  at request time — the `Sitemap:` directive must be a fully-qualified URL and
  this app answers on `vikyplus.ir`, `www.vikyplus.ir` and the Liara address
  alike, and **every franchise has a sitemap of its own** at
  `/{branch}/sitemap.xml`, a list no file could know.
  Three things worth reading before touching either:
  - **The sitemap route is registered inside the storefront closure**, so it is
    mounted at the root and again under `/{branch}`. That is the format's rule,
    not tidiness: a sitemap may only name URLs at or below its own path, so
    `/shiraz/products/…` has to be listed from `/shiraz/sitemap.xml`. It also
    means `ResolveTenant` has already bound the branch, which the queries
    depend on — `Product::listable()` reads a price, prices belong to a branch,
    and with nothing bound it correctly returns nothing. (The Torob feed binds
    central by hand for exactly this reason; it is a POST from a machine, not a
    visitor at an address.) `robots.txt` is registered once at the host root
    instead, **before the `{branch}` group**, which would otherwise match
    `robots.txt` as a branch name.
  - **`RobotsAndSitemapTest::test_every_url_in_the_sitemap_answers` renders
    every page the file names**, and it is the guard the way `ContentPagesTest`
    counting dead footer links is. A sitemap is a list of promises made to a
    machine that never reports back: a slug renamed in the panel or a route
    renamed here breaks one silently, and it surfaces as a line in somebody
    else's crawl report weeks later. The other half is what must *not* be in
    it — `/cart`, `/checkout`, `/account…`, `/orders…`, `/admin`, the vendor
    panel and `/search` (a query string is an unbounded space of pages). None
    of that failing is visible from a happy-path test.
  - **`Disallow: /vendor/` keeps its trailing slash.** A Disallow is a prefix
    match, so `/vendor` would also match `/vendors/apply` — the public
    «فروشنده شوید» page — and deindex it with nothing going red. The franchise
    paths are written out one branch at a time rather than reached with a `*`,
    which is an extension not every crawler honours; no rule about `/cart`
    matches `/shiraz/cart`.
  There is **no `priority` and no `changefreq`**: Google has ignored both for
  years and every number anyone writes into them is invented. `lastmod` is
  there only on the URLs with one row behind them — a product, a section, an
  article — and carries that row's own timestamp; the fixed pages carry none
  rather than a date derived from something that is not quite what changed.
- **Being found has a bill, and it arrived as a 502.** Shipping the sitemap on
  09 Sept did what it was for: it handed every crawler a list of ~128 product
  pages and invited them to walk it. Four days later ترب reported that a
  shopper pressing «خرید از ویکی پلاس» lands on **502 Bad Gateway**.
  Read the error before theorising — a 502 means Liara's edge took the request
  and the PHP app did not answer, so the domain, the TLS, the route and the
  link from ترب are all fine and the fault is behind the edge. And **ترب itself
  is not the load**: it does not crawl, it POSTs once to the feed and takes the
  whole catalogue back in two requests. It only sends *visitors*, so its users
  see whatever everyone else sees at that moment; they are just the ones who
  reported it.
  Measured here on the seeded catalogue, since nothing can reach production:
  a product page is **35 queries and ~83ms**. Put through the ratios in the
  Liara block above (PHP 13–16×, a query ~11×) that is **about a second of CPU
  per product page on the live machine**, which agrees with the 915ms already
  recorded for the home page. There is no page cache in front of the storefront,
  so a crawler walking the sitemap costs one of those per URL and whatever
  overlaps past the worker pool is a 502 for whoever else is arriving.
  Three things were done about it, and **none of them is the fix**:
  `SitemapController` caches its built XML for five minutes (**keyed by host as
  well as branch** — every `loc` is absolute and built from the request's host,
  so one key for vikyplus.ir and www.vikyplus.ir hands a crawler on one domain
  a file full of the other's URLs); `robots.txt` asks for `Crawl-delay: 10`,
  which Googlebot ignores and Bing and the smaller aggregators honour; and
  `Sellers::forMany()` prices a whole shoe's sizes in one query where the
  product page used to run one per size. **The fix is the Liara plan**, for the
  reason the table above gives: the ratio is the same on pages of very
  different weight, so it is the machine and not a code path. Do not re-derive
  that either — and note that `check-parity.js` and the test suite cannot see
  any of this, because they render pages one at a time on a fast machine.
- **ترب shows several of this shop's shoes twice, and the field that would fix
  it is deliberately still null.** Reported alongside the 502 above: 128
  products indexed, «چند عنوان تکراری/کم‌دقت». The cause is upstream of the
  feed — `basalam:import` makes **one product per supplier listing** and a
  supplier lists each colourway separately, so six colourways are six products
  here with six near-identical titles. `product_group_id` in
  `TorobFeedController` is their way of collapsing those into one entry, and it
  is null because **nothing in this catalogue knows which products are one
  shoe**: Basalam sends no group, `colorways()` groups variants *inside* a
  product rather than products with each other, and the only signal left is the
  title. Writing that rule means deciding two names are the same shoe with the
  colour words removed — and getting it wrong in the loose direction merges two
  different shoes into one ترب entry, which costs more than the duplicates do.
  The full reasoning is in the field's own comment. **Whoever picks this up
  needs the live titles in front of them**, from `/admin/catalogue` or a
  `page_uniques` fetch of the feed, not memory — and their own warning applies
  to this id once it starts being sent: «در صورت تغییر شناسه‌ی محصول، محصولات
  شما در ترب از دسترس خارج می‌شوند».
- **A shoe the shop stops selling keeps its address, and a retired product page
  is a 200 and not a 404.** ترب, 15 Sept: «آدرس نمونهٔ https://vikyplus.ir/
  products/golden-goose … صفحهٔ معتبر محصول را باز نمی‌کند … آدرس‌های قدیمی مانند
  نمونهٔ بالا خطای کالا وجود ندارد ندهند». `golden-goose` is one of the five
  setup shoes, archived by `take_the_five_setup_shoes_off_the_shop` on 07 Sept
  — retired and not deleted, so only the page went. **An aggregator reads that
  404 as «کالا وجود ندارد» and questions the whole feed**, and nothing here
  could see it: every test renders a product it has just seeded, and no check
  asks what an address does after the shop stops using it.
  `ProductController` renders `shop/gone.blade.php` for a retired product now —
  the name, «دیگر در فروشگاه عرضه نمی‌شود», and four things the shop does have —
  at 200 with `X-Robots-Tag: noindex`, which is the shopper and the crawler
  answered separately. **Not a redirect**: nothing in this catalogue knows two
  products are one shoe (same missing fact as `product_group_id`), so the
  target would be a guess, and a 301 cannot be taken back out of an index.
  Three things it does not touch, all asserted in `RetiredProductPageTest`:
  the shoe stays out of the listing, the sitemap and the feed; **a shoe this
  *branch* does not list is still a 404** (it is on sale at central, so «دیگر
  عرضه نمی‌شود» would be false); and a slug that was never a product is still a
  404. The feed's own addresses were never the fault — `page_url` is the
  product's own route — and that test now opens every URL the feed sends.
  Five tests that asserted «off the shop» *as* a 404 were changed with it.
- **⛔ A product page told a machine nothing about the product, and that is
  what ترب's two tickets were really about.** «لینک‌های ارسالی شما همچنان فاقد
  محصول می‌باشند و محتوای کالا در آن‌ها یافت نمی‌شود. این موارد مربوط به زیرساخت
  سایت شماست.» Measured **from a GitHub runner** on 19 Sept, against a live,
  in-stock, entirely ordinary product page — the runner trick works again, the
  network path to Iran recovered some time before 17 Sept:

  | field | what the live page sent |
  | --- | --- |
  | `<title>` | `VikyPlus` — on all 128 products |
  | `<meta description>` | the same site-wide sentence on every page |
  | `og:*` | none |
  | `<link rel=canonical>` | none |
  | JSON-LD | **0 blocks** |
  | `itemprop` | **0** |

  The shoe's name, its price and its stock were all on the page **as words for
  a person and in not one field a program reads**, so «محتوای کالا یافت نمی‌شود»
  was a literally accurate description of this site and had been since the
  first product page was built. **Nothing here could fail on it**: every check
  in this repository renders a page and counts pixels, which is a question
  about what a *person* sees. `ProductPageIsLegibleToAMachineTest` asserts the
  fields instead, and it is the only thing that can see this class of fault.
  `App\Support\Seo\PageFacts` is the one place those facts are built, so the
  head, the Open Graph tags and the JSON-LD cannot drift apart.
  Three things to know: the hooks (`@yield('meta')`, and the per-page
  description) are in **`layouts/storefront.blade.php`, which is hand-owned**,
  because `partials/head.blade.php` is generated and a hand correction in it is
  deleted the next time `make-blade.js` runs; the description is **swapped into
  the tag that is already there** rather than added beside it, since a second
  `<meta name="description">` does not replace the first and a page that
  defines none renders the head byte for byte as the generator wrote it (that
  is what keeps `check-parity.js` at zero — measured: identical pixel counts
  with and without this change); and **prices are Rial declared as `IRR`**,
  where `TorobFeedController` divides by ten because ترب's schema asks for
  Toman. Same money, two schemas, and being wrong either way is a factor of
  ten in public.
- **A retired shoe's address goes to the same shoe when the shop still sells
  it.** ترب's second ticket came with a screenshot of `/products/golden-goose`
  showing the «دیگر عرضه نمی‌شود» panel — **while the live shop lists seven
  Golden Geese.** `basalam:import` makes one product per supplier listing and
  the supplier lists each colour separately, so the retired row is
  «کتونی گلدن گوس» and the live ones are «کتونی گلدن گوس رنگ صورتی Golden Goose»
  and six more. The shoe is not gone; the row is.
  `ProductController::sameShoeStillOnSale()` is the rule and it is deliberately
  the strict one: **same brand, and the live title must contain the whole of
  the retired one folded** — «the same name with a colour added», which is how
  this supplier names a colourway. That is not the fuzzy matching
  `product_group_id` refuses for this same catalogue: that one has to decide
  two *different* names are one shoe, this one only recognises its own name
  inside a longer one. A retired product with no brand gets the gone page,
  because without that fence a short name could swallow half the shop.
  **302 and not 301**: a permanent redirect claims these two rows are one
  product for ever, which nothing here knows, and it is the one kind of wrong a
  crawler will not let the shop take back.
- **⛔ Fixing that shoe's *page* twice did not fix it, because ترب were reading
  the *feed*.** Their third ticket, 2026-09-20: «محصول نمونه‌ای که قبلاً با آدرس
  کوتاه golden-goose ثبت شده بود، هنوز در فهرست فعلی محصولات ارسالی سایت یافت
  نمی‌شود». Both earlier rounds — the gone page, then the 302 above — changed
  what a *browser* gets at that address and neither touched
  `TorobFeedController`, which had never heard of either. Asked for that
  address the feed returned `products: []`, **and an empty list is exactly how
  their schema spells «this product no longer exists»** («در دریافت تک محصول
  باید لیست خالی برگردانده شود»). So for five days the shop redirected a
  shopper to the pink Golden Goose and told ترب, about the same address in the
  same minute, that a shoe it has seven of did not exist. **«اطلاعات ارسالی
  سایت» is the feed, not the page** — read which of the two a ticket names
  before fixing anything.
  `withSuccessors()` is the fix: an address or an id that belonged to a retired
  product is answered with the product the shop sells in its place, carrying
  **that** product's `page_unique` and its final public `page_url`, which is
  their instruction read back («آدرس نهایی و عمومی همین محصول … و آدرس‌های
  قدیمی را اصلاح کند»). Four things hold it:
  - **The rule is `App\Support\Catalogue\SameShoe` and it is shared with the
    page's redirect, not copied.** Two rules deciding what one address means is
    how the page and the feed came apart in the first place; it was a private
    method on `ProductController` and is now the one place either asks.
  - **The retired row itself never enters the answer**, and the correction
    never reaches the paged listing. The successor is already in the feed on
    its own account, so sending the retired row too would add a second entry
    for one shoe — which is the «چند عنوان تکراری» they complained about
    separately. A retirement stays a retirement: out of the listing, the
    sitemap and the feed's own pages.
  - **It does not invent a successor.** A retired shoe with nothing like it on
    the shelf is still an empty list, because that is then true.
  - **Asked for the old address and the new one together, they get one row.**
    Their index keys on `page_unique`, so the same id twice in one answer is a
    contradiction rather than a duplicate.
  What is still **not** fixed by any of this is `product_group_id`, which is
  the other half of «سایر محصولات مشابه» and is still null for the reasons in
  its own comment — nothing in this catalogue knows which products are one
  shoe, and whoever writes that rule needs the live titles in front of them.
- **The feed speaks both of their pagination shapes now.** `date_added_desc`
  and `date_updated_desc` are numbered pages; `product_id_desc` is their
  cursor shape — `{"sort": "product_id_desc"}` for the first page, then
  `next_cursor` handed straight back as `cursor`, with `page`, `limit` and
  `size` not sent at all. **`next_cursor` is in every answer**, null in the
  shapes that have none, because a key that appears only sometimes is a key
  somebody's parser reads as missing. The cursor is worth having over an
  `OFFSET` for a reason this catalogue really has: the panel publishes and
  migrations retire *while* ترب is walking it, and a numbered page shifts under
  them — a shoe handed over twice, or never, and the second is invisible from
  here. `id < cursor` is the same set whatever else arrives.
  `current_page` in that shape is counted from the cursor and is a label only;
  `total` and `max_pages` may be null by their schema and this shop sends the
  real figures, which is the only thing that lets them tell a crawl that
  finished from one that stopped early. `TorobFeedTest` walks a catalogue of
  more than a hundred products end to end and fails if any product arrives
  twice or not at all — nothing smaller than a real second page can see an
  off-by-one there.
- **The footer says «آدرس حضوری فقط برای خرید عمده است» above the address, and
  `footer.blade.php` was edited by hand to say it.** «جایی که تو وبسایت آدرس
  حضوری زده شده بالاش بولد بنویس» — the counter is wholesale-only, `/about` and
  `/wholesale` had said so in their own prose since they were written, and the
  footer, which is on every page, said nothing. It is in `theme/make-rtl-page.js`
  (`FOOT_ONLY_WHOLESALE`, both footers) **and** hand-applied identically to the
  generated `storefront/resources/views/partials/footer.blade.php`, because
  `make-blade.js` still cannot run on a clean checkout — the «expected 8 inline
  scripts, found 9» landmine in the bullet above. Hand-editing a generated file
  is normally forbidden and this is the exception that proves it: the generator
  carries the same change, so whenever that landmine is cleared and
  `make-blade.js` runs, it writes the identical markup and this hand edit
  disappears without a diff. **Change one and you must change the other**, or
  the next regeneration silently drops it.
- **An always-on animation must be infinite and start on its visible frame, or
  it breaks two checkers.** The note blinks, at the client's instruction —
  «یذره بزرگتر بشه و حالت چشمک زن داشته باشه» — and `check-parity.js` and
  `check-css-subset.js` both screenshot with `animations: 'disabled'`, which
  **fast-forwards a finite animation to its end and cancels an infinite one to
  its initial frame**. So `.vp-wholesale-only`'s keyframes put `opacity: 1` at
  0% and the dip at 50%, and both checkers draw the same pixels every run:
  measured identical at all four widths afterwards. A finite blink, or one
  starting faded, lands each run on a different frame and reads exactly like
  the countdown clock did — a convincing diff that is really a clock.
  The size is `1.15em` and not a pixel count, because the sentence is printed
  where the body text is 13px, 13.5px and 15px, and one fixed number would be
  larger than its neighbours in the footer and smaller than them on `/contact`.
- **Prose comments in a template change `CssSubsetTest`'s fingerprint.** The
  vocabulary is `[A-Za-z_][A-Za-z0-9_-]+` over the whole file, so Persian copy
  really is free — as the bullet above says — but **English words in a Blade or
  JS comment are not**. Five words in one comment («faded», «louder»,
  «qualification», «qualifies», «quieter») failed the suite. The fix is the
  documented one and it is cheap: re-run `make-css-subset.js`. When no *class*
  was added the three cut sheets come back **byte-identical** — verify with
  `md5sum` — and then only `subset.json`'s fingerprint has moved and
  `check-css-subset.js` has nothing new to look at.
- **⛔ The previous website's product addresses were never served here, and
  that is what «۳۸ تا از محصولات ما در دسترس نیستن» was.** ترب, 2026-09-21.
  The old site addressed a product as **`/product/<category>/<slug>`** —
  singular, section in the path — and this one serves `/products/{slug}`.
  Measured from a runner against the live site, the example they sent:

  | | |
  | --- | --- |
  | they hold | `/product/کفش/کتونی-نایک-مدل-وومرو-۵-رنگ-قهوه-ای-nike-vomero-5` → **404** |
  | the same slug under `/products/`, either case | **404** |
  | the shop | `/products/کتونی-نایک-وومرو-Nike-Vomero-5-رنگ-قهوه-ای` → on sale |

  **Two things are different, not one**, and missing the second wastes the
  round: the path *and* the slug. The old site wrote «مدل», spelled the five
  «۵», put the Latin name last, and **cut long slugs mid-word** — three of the
  addresses they sent end `-ai`, `-air-jor`, `-adidas-sa`. So nothing that
  compares slugs can match them, folded or not, and the four ordinary reasons
  a product leaves the feed are all innocent.
  `App\Support\Catalogue\ProductByOldAddress` is the answer and it is **one
  rule, not a list** — «نباید تک تک درست کنی … این مشکل باید ریشه ای حل بشه».
  It scores a live product by how many of the address's words it carries.
  Five things make that safe:
  - **⛔ It scores the product's *slug* as well as its title, and the first
    version did not — which is why it shipped green and answered 404 on every
    one of those addresses for a day.** This shop's titles are terse and its
    slugs carry the identity, because `basalam:import` writes them that way.
    Read off the live sitemap and the live pages, 2026-09-21:

        title  کتونی نایک وومرو                              ← all five colourways, identical
        slug   کتونی-نایک-وومرو-Nike-Vomero-5-رنگ-قهوه-ای

    Scored on titles the live vocabulary holds **no colour word, no Latin name
    and no «۵»**, so most of an address's words count for nothing, `wanted`
    falls under `SHORTEST` and the address is refused before it is ever
    scored. Simulated against all 148 live slugs: nine of nine refused on
    titles, nine of nine correct with the slug in. **The tests could not see
    it** — they seeded shoes titled «کتونی نایک وومرو Nike Vomero 5 رنگ قهوه
    ای», which is this shop's slug spelled with spaces and a title no product
    here has ever had. `OldProductAddressTest` is built on real slugs now, and
    13 of its 19 fail if the slug is taken back out. **Read the live
    catalogue before writing a fixture for it**: `/sitemap.xml` from a runner
    lists every slug in one request, and the two previous rounds of this bug
    were both lost to inventing one.
  - **A word no title or slug on this shop uses is not counted at all.** This
    is the line that makes it survive their addresses: `ai`, `jor`, `sa`,
    «مدل» and «محصول» match nothing, so scored raw they drag a plainly-right
    shoe under the threshold. It tightens the other way too — an address for a
    shoe this shop does not sell keeps almost none of its words and is refused
    rather than matched to whatever scored highest.
  - **The words must name one shoe, and that is the fence.** Every candidate
    at the top score has to be the same shoe; two different ones there means
    the address never said which.
    **⛔ "The same shoe" is not "the same title", and reading it that way is
    what kept `/products/golden-goose` a 404 until 2026-09-26**, when ترب
    closed a ticket on it — «در لینک ارسال شده شما محصولی نمیباشد». This
    catalogue names a colourway **two different ways** and both are live:

        کتونی آن رانینگ            ← six products, one title, colour in the slug
        کتونی گلدن گوس رنگ صورتی   ← seven products, seven titles, colour in the title

    So a title test passes the first family and fails the second, though each
    is one shoe in several colours. `whatItIsBesidesTheColour()` is the rule:
    strip the product's own `display_color` words from its identity and
    compare what is left. It is the panel's own column, not a guessed list of
    colour words, and it still tells «ساق کوتاه» from «ساق بلند», which is why
    `jordan-one-air` is refused. **Do not compare titles on this shop for
    anything** — measure the families first. This replaced «a tie is refused», and
    that is what had kept `/products/nike-v2k-run` a 404 while the shop sold
    eight V2Ks — the address names a make and no colour, so all eight tie and
    there is nothing to separate. There was nothing to separate.
    `SameShoe` has always picked the first of seven live Golden Geese for the
    same reason, and the two rules contradicting each other over one address is
    the fault this file keeps paying for. Among equals it uses `SameShoe`'s own
    order — on the shelf first, then oldest — so two requests a second apart
    agree. ترب asked for that address by name on 2026-09-21.
  - **Still broken by specificity first**: two of their addresses are the same
    shoe in white, one ending «رنگ-سفید-مشکی-ai» and one «رنگ-سفید-air-jor».
    Among shoes that satisfy an address equally, the one saying least beyond it
    is the one the address names.
  - **The winner must carry every usable word** (`ENOUGH` is 1.0). Measured
    against the live catalogue, all nine of ترب's addresses score 100% on their
    winner, so the old 0.6 was buying nothing — and what it cost is exact: a
    retired «کتونی گلدن گوس» matched a live «صندل مجلسی گلدن گوس رنگ طلایی» on
    two words of three, and a sandal is not the trainer.
  - **More than half the address must be words this shop uses** (`KNOWN`).
    Dropping an unknown word is right one word at a time and wrong in bulk:
    when most of an address is unknown, the missing words are the identifying
    ones. «کتونی نایک وی۲کی ران» against a shop whose only Nike is an Air Max
    keeps «کتونی» and «نایک», carries both, and would otherwise redirect.
    Measured: addresses that should resolve run 50%–100% known, that case is
    29%. **Exactly half passes** — `on-cloudtilt` is the reason: the shop
    writes that model «کتونی آن رانینگ ON Running», so `cloudtilt` matches
    nothing and `on`, which is on those six products and nowhere else in 154,
    is all that survives. One word of two was refused, and that 404 is the
    other half of the same ترب ticket. A rare word that survives is evidence;
    this fence is against an address that is *mostly* foreign to the shop.
  - **There is no minimum word count any more.** It was a proxy for the three
    fences above and it was refusing `nike-v2k-run`. Taking it out without them
    let the sandal and the Air Max through; each has its own case in
    `RetiredProductPageTest` and `TheSetupShoesAreOffTheShopTest`, which is how
    both were caught.
  **Two more holes, from Search Console's 404 list (2026-12-14), measured from
  a runner against the live site — 20 of 54 redirected, 34 were 404.** Twelve
  live Converse Low slugs glue `ساق-کوتاهConverse`, so «کوتاه» was never one
  of their words; `words()` now splits a Latin word from a Persian one. And
  «کتونی», «ونس», «کفش», «رنگ», «مدل» (`NOT_IDENTITY`) are dropped from the
  address before anything is counted — the old site said «کتونی» where the
  shop's Travis Scott and Samba slugs say «نایک»/«ونس», and one Travis slug
  has no «رنگ». The old `/blog…` and `/shop?discount=true|filter=bestseller`
  go to `/articles` and `/products?sale=1|sort=bestselling`. What still 404s
  on that list is right: a colour not sold, «کالج پولو», «نایک ایرفورس»,
  «نایک جردن» (two shoes), and the deleted test items `tsty` and `mhsol`.
  It answers in three places, all through the same rule, because the page and
  the feed disagreeing about one address is the fault this repository has now
  paid for three times: the old scheme (`OldAddressController`),
  `/products/{slug}` when no row has that slug (the route's `missing()`), and
  `TorobFeedController::withOldAddresses()`. **302, never 301** — the match
  rests on a title.
  A retired product is asked through **`ProductByOldAddress::forRetired()`**,
  which passes its title *and* its slug — one named constructor rather than
  the same two lines in `ProductController` and `TorobFeedController`, because
  those two disagreeing about one address is the fault this file has paid for
  three times. On terse titles the slug is the half carrying the colour: «ونس
  آدیداس سامبا» is three words and is what a dozen live shoes are called, so
  asked on the title alone every retired row on this catalogue is refused for
  being too short — a wrong answer dressed as a careful one.
  It is also the second rule behind a retired product, after `SameShoe`'s
  containment: the five setup shoes are named «کتونی جردن وان ایر» where the
  shop's own are «کتونی نایک مدل جردن وان ساق کوتاه …», so containment finds
  nothing and the shoe looked gone. **`/products/jordan-one-air` is still
  refused on purpose**, and since the row was deleted it is a **404** rather
  than the retired page. The reason is now stated by the rule itself: the shop
  sells Jordan One in «ساق کوتاه» and «ساق بلند», the address names neither,
  and two different shoes at the top score is exactly what the one-shoe fence
  refuses. That is the client's own decision reached without a list — a guess
  about which model, on an address an aggregator holds, is worse than no
  answer. If the catalogue ever carries one Jordan One where it now carries
  two, it starts redirecting on its own.
- **Every page names itself to a search engine, since 2026-12-01.**
  `App\Support\Seo\PageHead` dresses the generated head for every storefront
  page (title + « | ویکی پلاس», description, robots, canonical, Open Graph,
  Google's verification tag) from a view's `title`/`description`/`canonical`/
  `robots`/`og-type`/`og-image` sections; `Canonical` puts every central page
  on `storefront.seo.canonical_root` (vikyplus.ir) and keeps a franchise on its
  own address; `PageFacts` builds the JSON-LD (Product, BreadcrumbList,
  CollectionPage, OnlineStore + WebSite/SearchAction, FAQPage, Article).
  `/brands/{slug}` is the brand's own page (the listing with `?brand=`, which
  now canonicalises to it). The words are written at **`/admin/seo`**
  («سئو», `catalogue.manage`): a brand's `description`, a section's
  `seo_title`/`seo_description` — the columns existed from the first
  migration with no screen, and the client was once told to fill them in
  before one existed. The vikyplus.ir property is verified in Google Search
  Console by the HTML tag (`storefront.seo.google_verification`) — **removing
  it un-verifies the shop.** `SearchEnginesTest` and `SeoPanelTest` hold it.
- **A first-time visitor and every crawler get a stored copy of a catalogue
  page** (`ServeStoredPageToNewVisitors`, 2026-12-01). A GET with **no session
  cookie**, on a route in `PAGES`, with no query beyond `page`/`brand`, is
  served from the cache with that visitor's own CSRF token put back in for a
  placeholder; anybody with a session gets the page built for them, so nothing
  personal is ever stored. Measured locally: home 49 → 7 queries, a product
  page 36 → 8; on the live machine that is most of the ~1s the probe records.
  Any save of a model a guest's page draws (`AppServiceProvider`'s list) calls
  `forget()`, which moves the version **and deletes the stored rows** — the
  live store is the database, which otherwise keeps every orphaned page for
  ever — and `TTL` (10 min) bounds what model events cannot see. Verified with
  curl against `artisan serve`: a stored page's token adds to the basket (302),
  a wrong one is still 419. `PAGE_CACHE=false` switches it off without a
  deploy; `PageCacheTest` holds it, and it is off in phpunit.xml.
- **ایمالز reads the shop through their own WordPress plugin's contract**
  (`EmallsFeedController`, 2026-12-02): POST `/wp-json/emalls_ext/v1/products`
  with `token`/`page`/`limit`, the token checked against
  `emalls.ir/swservice/wp_plugin.ashx` and remembered an hour, served anyway
  when Emalls cannot be reached (their plugin's rule), prices in Toman. Emalls
  publish no document for a non-WordPress shop; the plugin (1.4.0, on
  wordpress.org) is the contract. Registered in `routes/torob.php` for the same
  no-CSRF reason as ترب's. The shop still has to register and give them the
  address. `EmallsFeedTest`.
- **اسنپ‌پی's credit-service search reads `/feeds/snapppay.json`**
  (`SnappPayFeedController`, 2026-12-14): their academy page «نمایش محصولات در
  جستجوی اسنپ‌پی» offers a WooCommerce plugin or «a fixed link» to a feed
  updated daily, and this is the second. A plain JSON array of their field
  names — `id`, `title`, `subtitle`, `link`, `image_link` (array, main shot
  first), `availability` (`in stock`/`out of stock`), `regular_price` and
  `sale_price` **in Toman**, `category`, `brand`, `description` (an object),
  `GTIN`, `color`, `size` — central's listable catalogue, built once an hour
  per host. GET and public (every figure is on the shop's pages), in
  `routes/torob.php` so it starts no session. The address goes to them through
  their porsline form; their crawler IPs (37.152.176.176, 185.206.94.25,
  185.206.93.115, 188.121.106.231) need nothing here, since nothing blocks by
  IP. Their rule: tell their support before renaming links or titles, so
  **`/admin/snapppay-feed` («لیست اسنپ‌پی») watches for it**: `FeedWatch`
  keeps what the feed last said per shoe (`snapppay_feed_entries`) and writes
  every renamed title, moved address (path only, so two hosts are one) and shoe
  that left the feed to `snapppay_feed_changes` until somebody presses «به
  پشتیبانی اسنپ‌پی خبر دادم»; `/admin/orders` says so while any wait. It runs
  whenever the feed is built and whenever that screen opens, and never throws.
  **SnappPay have no API for a merchant's ticket**, so the screen writes the
  message to their support out in full (`message()`: old and new name, old and
  new full link) beside a «کپی متن» button, for pasting into their portal.
  `SnappPayFeedTest`, `SnappPayFeedWatchTest`.
- **«تعیین وضعیت سفارش‌ها»** (`/admin/orders/status-sheet`) lists
  `Order::awaitingDispatch()` — confirmed (pressed «تأیید» or paid) and not
  sent — so an order stays on it day after day until it ships; the orders list
  says how many at the top. Tracking codes are `TrackingNumber`: Latin letters
  (Tipax) and digits, at most 24, upper-cased. `OrderStatusSheetTest`.
- **Articles can be queued**: `status = published` with a `published_at` to
  come is «زمان‌بندی‌شده» in the panel and goes up by itself on the day —
  `scopePublished()` already waits for the date, so no cron. The four guides of
  2026-12-02 are queued a week apart from the morning after their migration ran.
- **The design gate used to hide the whole page from a crawler that does not
  load stylesheets; fixed 2026-12-01.** With `*.css` blocked a product page
  rendered `visibility: hidden` and 82 characters — «سایت در حال به‌روزرسانی
  است» — on every page of the site. The notice path now appends the opaque
  overlay **and then** reveals the document with `overflow:hidden`, so a person
  still sees only the white notice and a text extractor reads the shop under it
  (measured on `/products` with tweaks.css aborted: 82 → 1,975 characters; the
  person's screenshot unchanged). Applied by hand to the generated
  `partials/head.blade.php` **and** in `theme/make-rtl-page.js`, which writes
  the identical markup — the same exception as the footer note, because
  `make-blade.js` still throws «expected 8 inline scripts, found 9» on a clean
  checkout; bumping that count also rewrites `partials/scripts.blade.php` and
  that drift still has to be understood before it ships. `DesignGateTest`
  counts three `show()`s now and asserts the third is under the notice.
  (With *every* stylesheet blocked, headless Chromium draws a blank white
  screen whether or not the document is revealed — measured on the old gate
  too, and caused by the unstyled stories row; not a regression.)
- **`/wholesale` and `/franchise` are the two things the shop advertises and
  had no way of hearing about.** «خرید تکی و عمده» has been on the front page's
  trust row and in the footer's strap since the template was dressed with no
  page behind it; the branch network is the largest thing in this application
  and a prospective franchisee had the telephone number and nothing else. Both
  are `EnquiryController`, one `enquiries` table with a `kind`, **not
  branch-scoped** (a franchise application is not Shiraz's to answer). The kind
  comes from the route, never the request body. **There is no mail provider, so
  the row is the delivery** — `/admin/enquiries` under
  `platform.enquiry.manage` is the other half of the feature, not an extra.
  Neither page quotes a wholesale price: there is no wholesale tier in the
  catalogue, so any number printed there would be one nobody decided.
- **The error pages have a shell of their own**, `layouts/error.blade.php`, and
  it must stay that way. The storefront shell's composers query the database and
  the mini basket's *throws* when no branch is bound — which is exactly the state
  a 404 for an unmatched route is in, so rendering the ordinary shell there turns
  a 404 into a 500. `ErrorPagesTest` asks for one with the tenant forgotten.
- **An enquiry is answered from `/admin/enquiries`, by text message, and the
  answer stays under it.** «چرا هیچ قسمتی برای پاسخ دادن به پیام نداریم تو
  پنل ادمین؟» — the screen could read and mark, and every answer left the panel
  as a phone call nobody wrote down. `enquiry_replies` holds what was said, who
  said it and whether it left (`sent_at`, or `failure` verbatim); the message
  goes to the number the enquiry was left with through `Sender::REPLY`. It
  **never** falls back to the code's pattern, which would put a paragraph in a
  six-digit blank. On the live `melipayamak` driver with no
  `SMS_PATTERN_REPLY`, `ApiKeySender` sends it as free text from `SMS_FROM`
  through the same host's `/api/send/simple/` — the first version threw there
  instead, and every reply read «پیامک فرستاده نشد» («چرا میزنه پیامک فرستاده
  نشد؟؟»). **A reply, unlike a code, throws on a refusal**, so the panel stores
  the provider's own words under it («علت: …») rather than saying «فرستاده
  شد» over a message that never left. A «جدید» enquiry
  moves to «تماس گرفته شد» when answered; a closed one stays closed.
  **The screen is one card per enquiry and must not go back to a table**:
  below 992 every panel table turns its rows into bordered cards, so a table in
  a card was «کادر تو کادر» on a phone. `EnquiryReplyTest` holds both.
- **⛔ An unpaid order gives its shoes back after an hour (fifteen minutes
  until 2026-11-15 — see the SMS bullet), and for three weeks nothing did.** «۲ بار کالای تستیرو … تا مرحله پرداخت با اسنپ
  پی رفتم پرداخت نشد … دیگه اون کالا ها تو فروشگاه نبود». `PlaceOrder`
  reserves at placing, and **no code anywhere released a reservation** except a
  cancel by hand, so every abandoned checkout took a size off the shop for good.
  `App\Support\Checkout\ExpireUnpaidOrders` lets go of the shoes of any
  `placed` order paid `online`, never confirmed by staff, whose last activity
  — placing it, or opening a payment attempt — is fifteen minutes old; the
  attempt clause is so nobody is cut off while still
  on اسنپ‌پی's pages. **The Liara app has no cron**, so what runs it is
  `ExpireUnpaidOrdersAfterResponse`, on the `web` group, which sweeps in
  `terminate()` at most once a minute (`Cache::add`) after the page has gone;
  `orders:expire` is the same sweep by hand and is scheduled for the day a cron
  exists. `pay()` sweeps first too. **A gateway return for an order that
  expired is not verified** — verifying takes money for shoes already back on
  the shelf; unverified, زرین‌پال refunds by itself and اسنپ‌پی reverts an
  unsettled purchase. It is off in the suite (`SWEEP_UNPAID_ORDERS=false` in
  phpunit.xml) and `UnpaidOrdersLetGoTest` turns it on where it is the subject.
  **⛔ It releases the stock and changes nothing else about the order — it is
  not a cancel.** The first version (01 Oct) went through
  `SettleOrder::cancelled()`, and every abandoned checkout turned into «لغو
  شد», fell out of the dashboard's «نیاز به رسیدگی» and the unpaid total, and
  read as gone: «تا ۱۵ دقیقه نگه دار منظورم فقط توی سایت بود تو پنل ادمین باید
  کل اطلاعات بمونه … اطلاعات رو اگه میتونی برگردون». Nothing had been deleted,
  but to the shop it had. Now `SettleOrder::lapsed()` releases and stamps
  `orders.reservation_released_at`; the order stays `placed` and unpaid with
  its lines and attempts, `Order::reservationLapsed()` is the question and
  `statusLabel()` says «پرداخت نشد، رزرو آزاد شد». `holdsStock()` is false for
  it, so a later cancel releases nothing twice; the shop's pay route refuses
  it; and `paid()` from the panel sells it out of what is free on the shelf
  *now*, or refuses with `CannotFulfil` if that has sold.
  `keep_lapsed_orders_in_the_panel` put back the orders the first version had
  cancelled — found by the release note `ExpireUnpaidOrders::NOTE` and by an
  audit row with no staff member, never one somebody cancelled on purpose —
  and did **not** re-reserve their stock.
- **⛔ The live app's SMS pattern variable is named «SMS_PATTERN » — with a
  trailing space.** Read off the Liara API on 2026-10-01: `env('SMS_PATTERN')`
  was null there, so on the `melipayamak` pattern driver every sign-in code for
  a number with no password threw inside `send()`, uncaught, and a shopper
  registering saw «ارور ۵۰۰». `config/services.php` reads both spellings, and
  `AccountController` now catches a sender that throws, deletes the code that
  never left and says so on the form. **Rename it in the panel** and the
  fallback becomes moot. The same API listing showed three variables named
  after console commands («php artisan config» …) — typed into the wrong box,
  harmless, worth deleting.
- **The sign-in code lives three minutes and there is no wait between codes.**
  «حداقل زمان … ۲ دقیقه» and «این محدودیتو هم بردار که میگه کد تازه ارسال شد
  تا یک دقیقه دیگر امکان ارسال کد نیست». `LoginCode::LIVES_FOR_SECONDS` is 180
  and the code step counts it down (`.vp-enter-timer`); `RESEND_AFTER_SECONDS`
  is 0. A new code no longer cancels the one before it — SMS arrive out of
  order — so `verify()` accepts any live code for the number. The route's
  hourly throttle (10) is the only brake on an SMS bill now.
- **⛔ The desktop shop is the phone's shop, generated, and the phone must not
  move a pixel.** «نسخه دستاپ فروشگاهش … هیچ شباهتی به نسخه موبایل نداره …
  اصلا نمیخوام نسخه موبایل حتی یک پیکسل تغییر». Above 992 the listing was a
  framed panel with a radio sidebar while the phone had grown stories, a search
  pill with a filter popup, a tab row with price and brand sheets, a category
  strip and its own cards. **`theme/make-desktop-shop.js` copies every
  phone-only rule for those parts, scopes it under `.vp-listing-panel`, and
  re-issues it at min-width 992** (the block «⛔ The desktop shop speaks the
  phone's language.» before the signature), then appends
  `theme/desktop-shop-extra.css` — the width, four columns and five from 1400,
  sheets at 460px, hover rings. Nothing below 992 is written: measured, the
  listing at 390 is byte-identical before and after. **Change a phone rule for
  the listing, re-run it**, then `sync-storefront-assets.js`. Two traps it
  already sprang: a hover `filter` on a tab made it the containing block of its
  own `position: fixed` sheet, which then opened pinned under the cards — the
  hover is a ring for that reason; and the stories' animations exist only in
  phone media, so their desktop copies are written **before** the stories'
  reduced-motion guard with a scoped guard of their own (`StoriesTest` holds
  the order). The sidebar's markup stays because the filter popup includes the
  same partial. **The size filter dropped itself**: the ticked size posted an
  empty value (its way of offering «untick»), so applying any other filter
  lost it, on the phone's popup too. Every size posts itself now and a script
  unticks a second press. `DesktopShopSpeaksThePhonesLanguageTest` holds both.
- **The home page has the shop on it, above the stepped sale** —
  `home/shop-window.blade.php`, «فروشگاه»: the listing's search, a «فیلتر»
  link to `/products?filter=open` (the listing opens its popup for that), the
  category strip and eight `shop.card`s, 2×4 below 992 and 4×2 above. The
  cards are `ShopController::opening()` — the listing's first page in its own
  order, **less any shoe with no photograph**, because the payment-test items
  were the newest and led it as grey boxes («چیین این کالاهای تستی»), and less
  anything sold out, which every front-page band drops (the listing keeps it
  as «ناموجود»). `BasalamImportTest` cuts this band out before asserting an
  import changed no band — a new shoe is meant to appear in it. The
  wrapper carries `vp-listing-panel` so the generated desktop rules dress its
  parts. Not in the static preview; `check-parity.js` hides it like the
  reviews. `HomeShopWindowTest` holds the order, the count and the photo rule.
- **Names are Persian letters only; a customer has a birth date; the panel
  lists who ordered.** 2026-10-20. `App\Rules\PersianName` (checkout, the
  code step, `/account`) refuses Latin letters and digits, server-side and in
  the input's `pattern`. `customers.birth_date` is asked **at registration
  only** — the code step for a number with no password — as three Persian
  selects (`shop/birth-date.blade.php`, read back by
  `App\Support\Calendar\BirthDate` through ICU's persian calendar in
  `Jalali`, which refuses ۳۰ اسفند of a common year), and is editable on
  `/account`. `/admin/customers` («مشتریان», `platform.customer.view`, granted
  to `admin`) is name, telephone and birth date of everyone with an order, plus
  a CSV with a BOM for an SMS panel; «who ordered» reads the `orders` table
  directly because `Order`'s branch scope returns nothing on a platform screen.
  The label prints on **A5** (a named `@page` in `print-sheet.css`, so the
  invoice keeps its size), stacked, with «نوع ارسال» and the order's lines. The
  order page draws a four-step trail and the tracking number, and invites
  anybody without a password to make an account. **An order now opens for its
  signed-in owner**: `mustBeTheirs()` used to accept only the session key
  checkout and the tracking form set, so every order link on `/account`
  answered 403. `CustomersAndParcelsTest` holds all of it.
- **Every uploaded or imported photograph has lighter copies, made on the
  server** (`App\Support\Media\SmallPhoto`, 2026-12-03). Measured on the live
  shop that day: 987 photographs, 194MB, and **58 PNG photographs were 106MB
  of it** — 1.8MB each. A `storage/` photograph gets `sized/<name>-640.webp`
  (cards, basket, thumbnails) and, when it is at least a fifth lighter,
  `sized/<name>-full.webp` at up to 1400 wide, which the page names instead of
  the original. **The original is never touched**; quality 90 differs from it
  by under one level in 255 (`PhotoCopiesTest` measures it). Copies are made
  at upload, at import, and for the backlog by `MakeSmallPhotosAfterResponse`
  (twelve a minute after a page, no cron) or `php artisan photos:small`. No
  GD, no copies, and every page is what it was. `photo_srcset()` takes a
  `sizes` for these; **the theme's own photographs keep their manifest and its
  one `sizes`**, which `check-parity.js` holds. `SMALL_PHOTOS=false` stops the
  making.
- **A delivered order's buyer is asked for a review by SMS, three days on**
  (`App\Support\Reviews\AskForReviews`, 2026-12-04), once, never for an order
  delivered more than 30 days ago, swept after a response every ten minutes
  (`AskForReviewsAfterResponse`, no cron). **Off until `SMS_PATTERN_REVIEW` is
  set** — the pattern is not approved at Melipayamak yet, and its approved text
  must match `Messages::TEXTS[Sender::REVIEW]`. **The text carries no link**:
  Melipayamak refused the first pattern (612959, 2026-12-09) because a link
  needs a starred eNamad, so it sends the buyer to their account, where a
  delivered order prints «نظر بدهید» beside each shoe (`shop/order`) opening
  it at `#vp-pdp-talk`. `ReviewLink` and `/r/{code}` (base36 id + an HMAC)
  stay for the day the eNamad allows a link again. Why: Google's Rich Results Test on a live
  page asked for `review` and `aggregateRating`, which only published buyers'
  comments can fill. Same day: a single-priced product's offer is an `Offer`
  (merchant listings read nothing else) with `shippingDetails` and
  `hasMerchantReturnPolicy` from `storefront.content`, and Adidas, Converse
  and Puma are brands read off the names — `BrandByName::fillBlank()` now runs
  when a product is made, which is the gap that left 130 of 198 without one.
- **The Basalam stall's reviews are on the product pages, for people only**
  (2026-12-09). `BasalamReviews` copies the stall's public reviews from
  `review.basalam.com/api_v3.0/vendor/1583151/reviews` (no token; ten a page —
  `limit=50` came back empty when measured) into `basalam_reviews`, once a day
  after a response (`FetchBasalamReviewsAfterResponse`, no cron) or by
  `php artisan basalam:reviews`. A review sits under the shoe whose
  `source_id` is its `productId`, under «نظر خریداران ما در باسلام», first word
  of the name only; the name and «دیدن همین نظرها در باسلام» open the shoe's
  page on the stall (`basalam.com/viky-plus/product/{id}`, measured to carry
  the same review), new tab, `nofollow`. **They never reach the JSON-LD**: Google takes review
  markup only for reviews written on the site, so `aggregateRating` stays the
  shop's own comments. 25 reviews, 4.9, on 17 shoes when built.
  `BASALAM_REVIEWS=false` stops the copying. `BasalamReviewsTest`.
- **`/installments` is «خرید قسطی کفش و کتونی با اسنپ‌پی و ترب‌پی»**
  (2026-12-09; both lenders live, per the shop). `PageController`, its
  questions in `partials/installment-faq` and sent as FAQPage, in the sitemap
  and the page cache, a reserved branch slug. **No instalment figure anywhere**
  — the gateways print their own. Every product page carries
  `.vp-pdp-instal` under the price at every width, linking to it; not beside
  the delivery line, which is hidden below 992. `/collections/sport-sneakers`
  («کفش ورزشی زنانه») came with it. `InstallmentsPageTest`.
- **A brand's and a section's page carry a buying guide, and the searches
  people type have pages of their own** (2026-12-05). `seo_body` on `brands`
  and `categories`, written at `/admin/seo`: blocks separated by a blank line,
  a block whose first line ends in «؟» is a question (`App\Support\Seo\Guide`),
  printed escaped on the listing's first page and sent again as FAQPage.
  `App\Support\Catalogue\Collections` is fourteen search pages at
  `/collections/{slug}` («کتونی سفید زنانه», «ونس زنانه», «نیم بوت زنانه» …):
  one section narrowed to names **or slugs** carrying a word — the slug
  because «کتونی نایک وومرو» keeps its colour only there — with their own
  title, canonical, guide and FAQ, linked under their section and the whole
  listing («جست‌وجوهای پرطرفدار»), in the sitemap and the page cache, and
  `noindex` while empty. `listed()` is cached ten minutes per branch. The
  copy in both was written against the live catalogue read from a runner that
  day, and keeps the rules: no «اصل», no prices, counts or sizes.
  A product page also lists «رنگ‌های دیگر همین کفش» by `ModelGroup`'s rule
  (the one ترب's `product_group_id` uses), and those are taken out of the
  similar-budget shelf under it; photographs' alts are the name with its
  colour. `CollectionPagesTest`, `OtherColoursShelfTest`, `SeoPanelTest`.
- **Articles reach the shop without a deploy, through the article inbox**
  (2026-12-09). «نمیشه مقاله … از طریق پنل ادمین خودمون بفرستیمش رو سایت که از
  کردیتمون روی لیارا کم نشه؟» — an article is a row, and a deploy to insert a
  row is credit spent on a rebuild. A JSON file under `articles/inbox/`,
  pushed on any branch, makes `post-articles.yml` POST it from a runner to
  `/api/articles/inbox` (`ArticleInboxController`, in `routes/torob.php` for
  the no-CSRF reason) with `ARTICLE_INBOX_TOKEN` as a bearer token — the same
  value in the Liara app's variables and the repository's secrets. It only
  **adds** (an existing slug is 409, untouched, since the shop may have edited
  it) and only **schedules** (a past date is refused; no date is a draft), so
  everything arriving is «زمان‌بندی‌شده» in `/admin/articles` first. No token
  set means the route answers 404. `ArticleInboxTest`. The daily SEO run writes
  its article there once the inbox is live; until then, as a migration.
- **A dated discount puts its prices back by itself: `PriceCampaign`**
  (2026-12-11, «کفش‌های یلدایی»). The stepped sale's window only decides
  whether a struck-through number is drawn — when `promotion_ends_at` passes,
  the lowered `price` stays. `PriceCampaign::start()` lowers each offer by a
  percentage (rounded by `OfferPrice::scaled`), keeps the old price struck
  through, sets the window and records what was there in
  `price_campaign_offers`; `end()`, run after a response at most once a minute
  (`EndPriceCampaignsAfterResponse`, no cron; `END_PRICE_CAMPAIGNS=false` in the
  suite), puts each price back **only if it is still the campaign's** — a price
  changed by hand meanwhile is left alone. An offer already discounted is
  skipped, never cut twice. The product page names the discount by the
  campaign's label («تخفیف یلدایی») instead of «تخفیف پله‌ای». The Yalda one:
  every red/crimson shoe (the `yalda-shoes` collection's own words), central
  branch, 5% (lowered from 10% before it shipped), until 2026-12-23 00:00
  Tehran. **A dice prize does not stack on it** — «فقط یکیش»:
  `Discounts::on()` leaves a line on a running campaign out of what a `DICE-`
  code discounts, applies it to the rest of the basket, and refuses it in a
  sentence when nothing else is there. A shop code typed by hand still
  applies.
  The home page draws it twice while it runs — a crimson «یلدایی» tile at the
  head of the category row and a band of the shoes under it
  (`App\Support\Promo\YaldaBand`, `home/yalda.blade.php`) — both only while
  an unrestored row of the campaign has an `ends_at` to come, so they leave
  with the prices and need no deploy. The tile's ring is an inward `outline`
  because the phone's row clips anything past the first tile's edge. Neither
  exists where `check-parity.js` draws, so it stays at zero. `YaldaShoesTest`.
- **«قیف فروش» is `/admin/reports/funnel`** (`FunnelController`, 2026-12-13,
  `report.view`, branch-scoped, the dashboard's `DateRange`): basket → order
  placed → reached a gateway → paid, from one cohort (what started in the
  period), then each gateway's attempts by `Payment::outcomeLabel()`'s four
  stories, the gateways' refusal sentences verbatim, the shoes most often
  put in a basket beside their paid orders, and the dice game to paid orders.
  **The first step is `basket_adds`**, written by `CartManager::add()`
  (unique per cart and size) — `cart_items` forgets a line when it is ordered,
  so nothing else knows a basket existed. Its migration copied in only the
  baskets still holding something; counts before 2026-12-13 are partial and
  the page says so. Demo orders are left out by their note. `SalesFunnelTest`.
  **«سفارش تستی»** (`orders.is_test`, a card on the order screen, «تستی» in
  the list) takes the shop's own test purchases out of the dashboard, both
  reports and the funnel through `Order::counted()` — and out of nothing
  else: the order stays listed, its stock and payments untouched. A new
  figure about sales should read through `counted()` too.
- **`/admin/digikala` sends shoes to the shop's Digikala seller account**
  (2026-12-14, «بساز»), over their Open API (`seller.digikala.com/open-api/v1`,
  spec at `/open-api/v1/doc/specification.yml`). **Their «توکن اختصاصی» page
  asks for an RSA-4096 public key before it issues a token**, which the first
  build did not know. So `Digikala\Keys` makes the pair on the server once
  («ساخت کلید» on `/admin/digikala`; a second press is refused, since Digikala
  changes a registered key only through support), the panel shows the public
  half to copy. Their «اعتبارسنجی» dialog then shows a **validation code
  locked to that key**; pasted into the panel it is unlocked (OAEP or
  PKCS#1 — and only printable output counts, because OpenSSL 3's implicit
  rejection turns a PKCS#1 ciphertext for another key into random bytes
  instead of an error) and traded at `/open-api/v1/auth/token` for an access
  and a refresh token. `Keys::token()` refreshes at
  `/auth/refresh-token` five minutes before the stated expiry, and `Client`
  refreshes once more on a 401. All three secrets are `encrypted` casts on
  `digikala_settings`, never shown back, never in a chat. `DIGIKALA_TOKEN` on
  Liara still wins when set. The self-token lasts a year (their page: to
  1406/09/18). **Every request carries `User-Agent:
  DigikalaTrustedBot/SelfToken/<seller code>`** (`DIGIKALA_SELLER_CODE`,
  default 1971352) — required since 1405/07/04 and written in no document this
  repository read; without it the gateway answers «Invalid User-Agent!» before
  it reads the token, so the panel's «آخرین استفاده» stays empty. The token
  call itself is exempt, which is why it alone worked. Their support said so
  on 2026-12-15 after a day of guessing other agents. **Their page also wants a «وب‌هوک»** before the token is
  fully active: `/webhooks/digikala` (`DigikalaWebhookController`, in
  `routes/torob.php`) answers 200 at once and treats a post as a doorbell —
  the body is never trusted or stored, it only triggers the order pull, at
  most once a minute. The panel shows that address with a copy button once
  connected. **Laravel's array `Http::fake` evaluates every stub on every
  request**, so two `Http::sequence()`s side by side drain each other —
  `DigikalaKeyTest` uses one closure for that reason.
  Price is `Digikala\Price`: a per-product override, else central's price ×
  (1 + `markup_percent`, default 28 — their ~22% commission) rounded **up** to
  1,000 Toman; Rial both sides. A section is matched once to a Digikala leaf
  category with its required attributes and package size; a brand is matched
  with an «اصل» flag — not original goes as brand 719 «متفرقه», `fake`, with
  `reference_brand_id`, never as the real brand. `SendProduct` walks their
  creation flow (detail validation → JPEG uploads via GD, each put through
  their own `images/ai` check — a refused main photo stops the send with its
  reasons, a refused gallery shot is dropped → attributes → title
  → save) and leaves the listing `submitted`; `FollowUp` (after a response
  every 15 min, `DIGIKALA_SYNC=false` stops it, `digikala:sync` by hand)
  reads `global_error_message` on the variant form — empty is the approval —
  then makes one variant per listed size and afterwards sends only changed
  prices and stock in batches; a size taken off the site goes as stock 0,
  never deleted. **Not yet run against the real API**: the attributes'
  request shape and the theme-value matching are read off the spec, so the
  first real send is the test, and a refusal lands verbatim in the listing's
  note. `DigikalaTest`.
  **Each shoe answers the attributes itself** (2026-12-15): «هر جایی که تو
  اطلاعاتی که من وارد پنل کردم اونجا بخوره … اونجا وارد بشه». A section's
  answers were one for every shoe in it, which in «بوت و نیم‌بوت» is false for
  half — tall and ankle, flat and a 10cm stiletto, zip and elastic.
  `Digikala\Attributes::for()` answers each attribute from, in order, the
  shoe's own saved answers (`digikala_listings.answers`, the «ویژگی‌ها» page
  beside every shoe), then `ReadFromProduct` — its name and description, read
  **next to the word each attribute is about** (upper after «رویه», sole after
  «زیره», cut at the next part of the shoe, «چرم صنعتی» as their «چرم
  مصنوعی») — then the section's. Nothing is guessed: no word, no answer. A
  required attribute nobody answered stops the send by name before anything
  uploads. The live boots' descriptions it was written against are the
  fixtures in `DigikalaAnswersTest`.
  **A shoe's other colours are answered with it** (2026-12-15): the
  «ویژگی‌ها» page lists them (`Digikala\Siblings` — same brand, a shared
  section, the same title once colour words are out; «ساق بلند»/«گرید A+»
  still separate) ticked, saves the same answers and «نوع کالا» to the
  ticked ones, and «ذخیره و ارسال» sends them all. «نوع کالا» and the
  division are required by Digikala and come from
  `category/{id}/validation` (`Digikala\Kinds`); a section picks the usual
  one, a shoe may override, and a send with none is refused here by name.
  **Every size asks `shipping_type: seller` first, fixed in `FollowUp` and
  not a setting** — «خودمون میخوایم ارسال کنه». Digikala's support told the
  shop a new seller may not be offered that yet, so a refusal about
  shipping is asked once more as `digikala` and the rest of that shoe
  follows; the listing's note says so. Nothing else falls back.
  **The day-to-day half is `DigikalaDeskController`** — four tabs under
  `/admin/digikala`, plus «سفارش‌های دیجی‌کالا» in the فروش group and a line on
  `/admin/orders` when one waits. Orders are their *ship-by-seller* list,
  copied into `digikala_orders`/`digikala_order_items` by `Digikala\Orders`
  (after a response every 5 min, or the pull button) — **their own tables,
  not `orders`**, whose branch, payments and CHECKs would all be false about a
  sale Digikala priced and took the money for. Next step, tracking code and
  cancelling a line are sent from the panel and the shipment is then read back
  from Digikala, never assumed. **The shelf is shared**: a new line comes off
  central's `branch_inventory` once (`sale` movement, `reference_type`
  `digikala_order_item`), a cancelled one puts back exactly `stock_taken`
  (`return`), never below `stock_reserved`, and a line the shelf could not
  cover is written in the order's note and stays short (`stock_settled`) —
  the fifth place that writes `branch_inventory`. Questions under products and
  support tickets are read live from Digikala and answered from the panel,
  never stored. **There is no API for a shopper's private message to a
  seller**; questions are the channel.
- **`/wholesale` is written for «خرید عمده کفش زنانه»** (2026-12-11): its
  title, H1, the sections it sells as links, and five questions in
  `partials/wholesale-faq` sent as FAQPage — no price, no minimum order, no
  size run, because none exists. An article on buying shoes wholesale links to
  it.
- **`.vp-page` is one link in the paginator**, not a page. It carries
  `display: grid; height: 38px`, and a panel that wore the name came out 64px
  tall with its whole content spilling out under the footer. The content pages
  are `.vp-doc`. Check a class name against `tweaks.css` before choosing it —
  the file is 15,000 lines and the collision is silent.
- The panel is at `/admin`, hand-built (no Filament, at the client's request)
  in the storefront's own materials — `resources/views/admin/` and
  `layouts/admin.blade.php`. Its branch comes from the **signed-in user**, not
  the URL; `php artisan staff:invite` makes an account, and
  `php artisan staff:password <email>` sets one — **not** a query-builder
  `update(['password' => ...])`, which skips the `hashed` cast and writes the
  plaintext, after which every sign-in 500s on `Hash::check`. That has
  happened; `BrokenPasswordTest` and `App\Support\Auth\Passwords` are what
  came of it.
- **A price is edited on the shoe's own screen as well as on `/admin/pricing`,
  and both write through `App\Support\Catalogue\OfferPrice`.** «چرا نمیشه از
  پنل ادمین قیمت های قبلیرو ادیت کرد؟؟؟؟» — it could, on the pricing screen,
  which is a different page with a different search box and no link from the
  product. On the product screen the price was **a line of text with nothing to
  press**, so from where the shop was standing the answer was «you cannot».
  The variant row is a form now, with both boxes: the price and the
  struck-through one, which is how a sale is started and — by emptying it —
  ended. **The offer's `status` is not touched from there**: that column
  belongs to the screen that asks about it, and turning a size off from the
  product screen is «بازنشسته کن» beside it, which already exists.
  `OfferPrice` holds the Toman→Rial parsing and the before-price check because
  **the moment two screens write a price, the rule cannot live in one of
  them** — and `refuse()` returns the *field* as well as the sentence, since an
  error about the before-price hung on the price box lights the wrong field.
  That last part is not hypothetical: folding the two checks together moved the
  key and `BranchPanelTest` caught it.
- **An order prints two sheets: `/admin/orders/{order}/label` and
  `/admin/orders/{order}/invoice`**, both `OrderController` and both a page of
  their own under `admin/print/` on a shell that loads nothing but the Persian
  face (a sheet of paper has no use for the panel's navigation or the design
  gate). The label is «یک طرف ادرس خودمون، یک طرفم ادرس مشتری»: the sender is
  the branch's own address, falling back to `storefront.contact.address` when
  the branch row has none — central's may not — and a پس‌کرایه parcel says so
  across the recipient's half. The invoice is every figure as the order stored
  it, never recomputed, plus **نقدی/اقساطی** and, for an instalment purchase,
  the down payment and each due date.
  **The instalment schedule is typed, not received.** Nothing اسنپ‌پی sends
  this shop carries it — `verify`/`status` say whether it went through, and the
  plan's one sentence is the button's description, which nobody may compute —
  so «برنامهٔ اقساط» on the order screen writes `orders.instalment_plan` (JSON,
  Rial, `Y-m-d`) and the invoice prints exactly that, or says out loud that it
  is missing. `Order::isInstalment()` is a settled اسنپ‌پی payment *or* a
  written plan (an instalment agreed at the counter has no gateway).
  `OrderPaperworkTest` holds all of it.
- **Every order line in the panel shows the shoe's photograph**
  (`OrderItem::photoPath()`: the line's colour, then the product's main shot).
  «از اونجایی که در سفارش مشتری امکان انتخاب رنگ فعلا غیره فعال هست» — so the
  **product page's colour row is off** (`placeholders.colors` is `[]`, and the
  five swatches are in the comment above it to put back), and the photograph
  is how the packer tells two identically-titled colourways apart.
- **Every payment attempt says which gateway it went to and what came of
  it**, on the order screen, beside the badge in `/admin/orders` (with a
  «درگاه» filter) and in the CSV. «مشخص باشه که مشتری … از طریق چه درگاهی
  می‌خواسته پرداخت کنه … بفهمم مشکل از کجا بوده». `Payment::gatewayLabel()`
  names the gateway (a later one by its driver's own `label()`),
  `outcomeLabel()` tells the four stories apart — paid, refused by the
  gateway, cancelled by the shopper, and «به درگاه رفت و برنگشت» for a
  pending row older than twenty minutes — and `payments.failure` (the
  gateway's own code and message, which every driver already wrote) is
  printed verbatim. `Order::latestPayment()` is what the list reads.
- **A photograph fills its frame; only the design's own cut-outs are fitted.**
  «عکس ها … کل قابشونو پوشش نداد … این مشکلو حل کن دیگه پیش نیاد». The
  `is-supplied` class (card, product page, basket, mini basket) was decided by
  `products.source`, which only `basalam:import` writes — so every shoe made in
  the panel was framed as a cut-out, drawn at 80% inside a grey box. Measured
  from a runner on the live listing, 2026-09-25: 143 imported cards covered
  100% of their frame and all 11 panel-made ones covered **64%**, every file
  square. It is decided by the photograph now: `VariantMedia::isCutout()` is
  true only under `assets/img/hero/` (the seeded cut-outs), and
  `Product::fillsFrame()` asks the main photograph. A new upload path is a
  photograph by default, so this cannot recur for a new way of adding shoes.
  `PhotographsFillTheirFrameTest` holds it.
- **A discount code works the same for cash and for instalments.** From
  2026-09-25 to 2026-10-07 it was cash only («کد تخفیف فقط برای خرید نقدی
  باشه»), and SnappPay's review refused that: «مصداق تمایز بین خرید نقدی و
  اقساطی هست و لازمه که امکان استفاده از کد تخفیف رو روی خرید درگاه اسنپ‌پی
  هم فعال کنید». The shop answered by lowering the dice prize to 5% rather
  than by keeping the rule. So `Gateways::offeredForOrder()` no longer drops
  a lender for a discounted order, the pay route and the eligibility endpoint
  no longer refuse one, and the checkout no longer says codes are cash only.
  The discount reaches SnappPay as `discountAmount` beside the basket, and
  `AfterReturns` apportions it on a return. **Do not bring the distinction
  back in another shape** — a smaller percentage for instalments is the same
  distinction, and it is a condition of the gateway, not a preference.
- **The dice game («تاس شانس») gives five throws and wins
  on a cycle.** `config('storefront.game')`: `tries` 5, `percent` 5, and
  `rig_cycle` 3,5,4 — the first player to throw wins on their third throw,
  the second on their fifth, the third on their fourth, then round again
  («… و این برا ۳ نفر بعدی و... هم تکرار شه»). `GAME_DICE_RIG_CYCLE=0` on
  Liara makes the dice honest; the older `GAME_DICE_RIG` is no longer read.
  The footnote «هر کاربر ۵ بار شانس داره» reads `tries`, and
  `theme/make-rtl-page.js`'s DICE_BAND spells the same number for the static
  preview — change both or `check-parity.js` notices.
- **`/admin/catalogue` has a bulk bar**: move to a section (replaces every
  section the product was in), add to a section (keeps them), onto the stepped
  sale (`FrontPagePlacement` band `ladder`, room for five — what does not fit
  is counted, and a product with no struck-through price is placed but will
  not be drawn until it has one), and **«ناموجود کردن در این شعبه»**. That last
  is the inventory screen's count in a loop — locked row, `adjustment`
  movement, down to `stock_reserved` and no further — so it is **the one more
  place that writes `branch_inventory`**, beside `PlaceOrder`, `SettleOrder`,
  the inventory screen and `stock:add`. It needs `branch.inventory.manage` on
  top of `catalogue.manage`. It is a stock change, not a retirement: the shoe
  stays in the listing, search and filters with «ناموجود».
  `CatalogueBulkActionsTest` holds all four.
  The loop itself is `App\Support\Catalogue\EmptyShelves`, shared with
  `2026_11_08_090000_reprice_ten_sneaker_models_and_shelve_the_rest` — ten
  sneaker models repriced and every other کتونی/ونس/نایک emptied, matched on
  the live titles *and slugs* (the low All Star's title stops at «ساق»), and
  by first word rather than section, because five live boots are ticked into
  «ونس و کتونی». `TenModelsRepricedTest` holds it.
- **`/admin/pricing` moves a whole filter's prices by a percentage.** «قیمت
  گلدن گوس هارو بالا ببرم همشونو ۲۰ درصد … نباید دونه دونه همه رنگاشو برم جدا
  جدا قیمتشونو ببرم بالا» — a shoe reaches this shop one colourway per product
  and is priced one row per size, so one make was thirty forms by hand. The
  screen has a **brand** filter beside its search box now, and a panel that
  applies ±X% to whatever the filter is showing.
  Four things hold it together:
  - **One query builds the list, the count on the button and the rows that get
    written.** A bulk change that matched a different set from the one on the
    screen would look right and be wrong in somebody's prices; `matching()` is
    written once for that reason, and the count is said twice — on the button
    and in the `confirm()` — because the number of rows is the only thing that
    distinguishes «the Golden Geese» from «the whole shop».
  - **The group is chosen inside the panel that changes it.** It was in the
    search bar at the top of the page first, looking like part of the search
    box, and the answer to a panel that said «روی ۸ قیمتِ فیلترشده» two cards
    below it was «فیلد انتخاب اون گروهی که قراره قیمتش بره بالا کو؟». It is
    still **one control and one form** — the select carries
    `form="vp-pricing-filter"`, so the page keeps a single idea of what the
    group is and only the select's position moved. The panel also **names the
    group in words** beside the count, and says «همه قیمت‌های این فروشگاه» out
    loud when nothing is chosen, which is the one group nobody should reach by
    accident. The panel is drawn even when the group is empty: hiding it hid
    the only control that could choose a different one.
  - **Both numbers move together.** `compare_at_price` takes the same
    percentage, or a raise walks the pair into
    `branch_offers_compare_at_above_price` and, before it gets there, shows a
    shopper a discount shrinking while the shop thinks it raised a price. A
    null stays null.
  - **`OfferPrice::scaled()` rounds to the nearest thousand Toman**, with a
    floor of one thousand. That is not taste: every price here is a whole
    number of Toman — `toman()` throws otherwise — and a percentage of an
    arbitrary price is not one. The floor is there because a percentage of a
    small enough price rounds to nought, and a shoe priced at nothing is an
    order the shop has to honour. **±20% is not a round trip**: ×1.2×0.8 is
    0.96, and the rounding is on top of that.
  - **Every row is written through the model, one at a time**, not as one
    `update` with an expression. It is slower on purpose: `BranchOffer` carries
    `RecordsAudits`, so this leaves a row per price saying what it was and who
    moved it, which is the only way back from a percentage typed in the wrong
    direction.
  Branch-scoped like everything else on that screen, so it can only ever reach
  the shop the person is signed in to — `BulkPriceChangeTest` asserts a
  franchise's prices survive a central bulk change, which is the one thing the
  screen itself would never reveal. **The percentage is typed in Persian
  digits**, so the box is a text input and the controller folds them: a
  `type="number"` refuses «۲۰» outright, with no message and nothing to press.
- **⛔ A product added in the panel used to be invisible on the site, and
  nothing said so.** «چرا وقتی یه محصول جدید از پنل ادمین اضافه میشه میزنه
  منتشر نشده؟؟؟؟» — `create()` built `new Product(['status' => 'active'])` with
  no `published_at`, so the date box came up empty, `store()` saved the null,
  and `purchasable()` wants a date in the past. The catalogue list then showed
  **«فعال» beside «منتشر نشده»**, which reads like a shoe that is on the shop.
  `create()` now opens with today's date in the box, and the field carries
  «خالی بگذاری، روی سایت دیده نمی‌شود» under it. **The fix is a value in the
  form and deliberately not a default in `store()`**: clearing that date on an
  existing product is how a shoe is taken off the shop, and a store that filled
  it in behind somebody's back would make that impossible.
  `PanelCatalogueEditingTest` holds both halves — that a new product opens
  published, and that an emptied date still unpublishes.
- **The shoes that fault had already stranded were put on the shop by
  `2026_09_19_150000_put_the_unpublished_panel_products_on_the_shop`.** Fixing
  the form fixes the next product, not the last one. **The fingerprint is
  `status = 'active'` with no `published_at`, and it is precise rather than
  convenient**: `basalam:import` stages an unpublished product as **`draft`**,
  and the five setup shoes and the payment-test product were retired to
  **`archived`** with their dates cleared — so none of those three decisions,
  each made on purpose by somebody else, is swept up. Every one of them has a
  test in `StrandedProductsGoOnTheShopTest` saying it stayed where it was.
  **An unpublished product is not a 404**: `ProductController` asks for
  `status` and a seller, and only `listable()`/`purchasable()` read
  `published_at` — so such a shoe has a page that opens for anybody holding the
  address, and is in no listing, no sitemap and no feed. That is what «فعال»
  beside «منتشر نشده» actually means, and it is why the fault was invisible to
  anybody who tested a link rather than searching the shop.
- **A product's photographs are chosen all at once and ordered by dragging
  them, and the number on the tile is the order.** «نباید عکسهای محصول دونه
  دونه از گالری بیان باید بشه همشو باهم سلکت کرد آورد بعد همونجا شماره گذاری
  باشه … و قابلت جابجای داشته باشه». It was one `<input type="file">` and one
  round trip per shot, so a shoe with six photographs was six uploads, and the
  order they happened to land in was the order the site drew them.
  `photos[]` takes the lot in one post and keeps the order the picker returned
  them in, which on a phone is the order they were tapped.
  **Number one is the main photograph** — `position` and `is_primary` are one
  fact now, written together by `writeTheOrder()`. Two answers to «which is
  first?» is how a gallery leads with one shot while the card shows another.
  **The first pass put «جلوتر», «عقب‌تر» and «اصلی کن» on every tile and was
  rejected on sight**: «جلوتر عقبتر چیه اصلی کن چیه». Three buttons asking to
  be understood, where picking the thing up and putting it down needs no
  explanation. They are gone; so is the `move` branch that served them.
  Four things hold the replacement up:
  - **Pointer events, not HTML5 drag-and-drop.** `dragstart` never fires on a
    touch screen, and the instruction describes a finger.
  - **It saves itself with `fetch` on drop**, and there is no save button: a
    page that reloads under your hand while you are arranging six photographs
    is what the button existed to avoid. That needs a token, so
    `layouts/admin.blade.php` carries `<meta name="csrf-token">` — without it
    the save is a silent 419.
  - **The line under the grid says what happened**, and turns red when it did
    not. The grid on screen is already in the new order, so a silent failure
    leaves it disagreeing with the shop with nothing to say which is true.
  - **An order that is not a permutation of what is here is refused whole.**
    The list comes from a browser, so a tab left open while another deleted a
    shot would name one that is gone or leave one out; writing it as far as it
    goes drops a photograph off the product and renumbers around the hole.
  **Reordering is the one thing on this panel that needs JavaScript**, which
  was the shop's own choice. Deleting and uploading still do not.
  `ProductPhotoOrderTest` is the guard and these routes had **no test at all**
  before it — the suite could create a product and price it and never asked
  what happened to its photographs, which is the part the shop touches most
  and where being wrong is silent.
  **Measured, because a photo grid is visual:** at 390 and 1440 the tiles
  number ۱..n with no sideways scroll, and dragging the fifth onto the first
  reorders, renumbers, saves and persists — checked against the database, not
  the screen.
- **A table cell that names itself keeps its own name on a phone.**
  `partials/admin-scripts.blade.php` labels every cell from its column heading
  so the panel's tables become cards below 992, and the price cell carries two
  labelled boxes of its own — the column's «قیمت اینجا» landed a third label
  between them. `data-label=""` on the cell is the answer, because
  `tweaks.css` already draws no `::before` for an empty one. Nothing else can
  see this: above 992 it is an ordinary table.
- **`php artisan demo:orders` fills the panel with pretend orders**, one in
  every state the shop can produce — unconfirmed, confirmed, late, shipped,
  delivered, cancelled before payment, refunded after it — because against an
  empty shop every screen in `/admin` reads zero and none of them can be
  judged. They go through `PlaceOrder` and `SettleOrder`, so the stock they
  take is really taken and the panel's own counts agree with them; they carry
  `MakeDemoOrders::NOTE` in `staff_note` and a 0999 telephone, which is all
  `--remove` trusts. **`--remove` gives the stock back**, walking a shipped or
  delivered one to «paid» first so the sale reverses. Every size keeps
  `--floor` units (1 by default): eight demo orders on a shop holding one of
  each size emptied «پرفروش‌ترین‌ها» and cut the home page by 1800px, which
  `check-parity.js` caught and `DemoOrdersTest` now holds. **On a shop with
  nothing above the floor — which is what production holds, one of each size —
  use `--lend`, never `--floor=0`.** `--lend` puts the units on the shelf
  first, as `inventory_movements` rows carrying `MakeDemoOrders::LENT`, and
  `--remove` takes them back off; measured on that shop, every size stays
  sellable and `check-parity.js` prints zero the whole time. `--floor=0` there
  empties all eight sizes and collapses the home page. Never wire any of it
  into a seeder or into `liara_pre_start.sh`.
- **`php artisan stock:add <pairs>` puts the same number of pairs on every size
  the shop sells**, and it is the third thing in this application that may
  write `branch_inventory`. «به کفش های موجود در فروشگاه برای هر کدام ده جفت
  اضافه کن» — **the unit is the size**, agreed with the shop before it was
  written: stock is stored per size, the size is what goes in a basket, and ten
  pairs of a shoe with no size named is not a number this schema can hold. A
  shoe with five sizes therefore takes fifty pairs.
  `PlaceOrder` and `SettleOrder` still own the stock that belongs to *orders*
  and nothing else may touch it; receiving goods is not that, it is the same
  movement `/admin/inventory`'s count writes, and this is that screen's
  `update()` in a loop with its transaction, its `lockForUpdate()` and its
  `inventory_movements` row kept exactly as they are. Four things it will not
  do: **open a shelf that does not exist** (a size priced here with no
  `branch_inventory` row has never been stocked — those are named in the output
  instead, because a silent skip is how a size stays at nought while everybody
  believes it was filled); **touch a branch it was not pointed at** (a
  franchise did not receive this delivery — central unless `--branch` says
  otherwise); **stock the payment-test product** («کالای آزمایشی، لطفاً نخرید»
  exists to be bought once and removed — `--everything` overrides); or **set a
  number rather than add to one** (it re-reads each row under the lock and
  adds, so a pair sold while it runs is not put back).
  `--dry-run` prints what would move. On production it asks first, `--force`
  means it, and **`2026_09_19_120000_put_ten_more_pairs_on_every_size` is how
  the first ten reached the live shop** — nobody runs a command there, only a
  migration reaches production. `AddStockTest` holds all of it.
  **Two facts about the table that make this safe, and that a hand-written
  update would get wrong:** `sellable_stock` is a **generated column**
  (`stock_on_hand - stock_reserved`, worked out by Postgres) and writing it
  throws; and there are three CHECK constraints — `stock_on_hand >= 0`,
  `stock_reserved >= 0`, `stock_reserved <= stock_on_hand`. Adding a positive
  number can violate none of them, which is what makes this safe to run from a
  migration at boot at all, where a throw would stop the shop from starting.
- **The daily deal's «فقط ۱ عدد باقی مانده» is copy on a banner, not a count,
  and it lives in `storefront.placeholders`.** «اونی که تو صفحه اوله فقط یک جفت
  مانده باید باشه … اخه اون حالت تبلیغاتی داره.» It was wired to
  `sellableStock()` for a while and that is what made it wrong: **the bar drawn
  beside it has never been read from the catalogue** — 8% on a desktop, 30% on
  a phone, both picked by hand, and `tweaks.css` says so above each of them
  («Neither number is read from the catalogue; both are drawn»). Counting only
  the sentence left the two contradicting each other, and the day the shop put
  ten pairs on every size the banner read «فقط ۵۰ عدد باقی مانده» over a bar
  eight percent full. `placeholders.daily_deal_units_left` is the number now,
  **and `null` there puts the count back** — the same escape `colorway_shots`
  has. What it claims stays checkable one click away: the product page prints
  the real sizes and the real shelf, and the structured data carries the real
  availability. Neither is touched by this.
  **The static preview spells the same sentence out** in
  `theme/make-rtl-page.js`'s `LADDER_DEALS`, so changing the number means
  changing that file too — `HomePageTest` fails in CI and names it, rather than
  leaving it to whoever next runs `check-parity.js`.
- **A parity number that moves after a stock change is the shop, not a
  regression** — check the shelf before reading it as one. Measured while the
  line was still a count: a full shelf moved the home page by **exactly 628
  pixels at every one of the four widths**, and it returns to the baseline to
  the pixel when the shelf is put back. With the number drawn it no longer
  moves at all: the same four figures with one pair on the shelf and with
  eleven. The preview is a static copy carrying the seeder's numbers, which is
  the same reason that file has to be told when `CatalogueSeeder`'s brand
  counts change.
- **The shop trades for real from 2026-09-07, and the pretend orders are off
  it.** «دیتاهای فیک از پنل ادمین حذف بشه … نباید با دیتای واقعی قاطی بشن» —
  `2026_09_07_090000_take_the_demo_data_off_the_live_panel` is the removal,
  because nobody runs a command on the live site and only a migration reaches
  production. **It calls `demo:orders --remove` for every branch rather than
  writing SQL**: taking a demo order away puts stock back, and stock moves in
  `PlaceOrder` and `SettleOrder` and nowhere else — a migration with its own
  `branch_inventory` update would be the third place, and its failure is a
  shelf short for orders that no longer exist. It never throws, because
  `migrate --force` runs under `set -eu` and a failed tidy-up would keep the
  shop from starting. **So both demo commands now ask before they *make*
  anything in production** (`ConfirmableTrait`; `--force` means it), while
  `--remove` is never gated. Anything put on the live shop from here is a real
  order somebody has to recognise by eye: a test placed through the real
  checkout carries no mark at all. `NoDemoDataOnTheLivePanelTest` holds the
  migration, including that a real order beside the demo survives it. The five
  seeded shoes went the same way that afternoon — see the bullet below on
  `take_the_five_setup_shoes_off_the_shop`.
- **`php artisan demo:product` puts one cheap buyable thing in the shop**, at
  `--toman=100000` by default, so a card can go through the gateway without
  putting a real one through a shoe that costs millions. It is a real product
  all the way down — variant, offer, stock, movement — because a shortcut on
  any of those exercises a path the shop does not have. **It is published and
  customers can see it**, so `--remove` afterwards; that retires rather than
  deletes, since an order that bought it keeps its line. It also prints which
  payment driver is live, because on `at-the-door` there is no gateway to reach
  and the test would look broken rather than absent. On production it asks
  before publishing one — `--force` is how to mean it — and `--remove` never
  does; the migration above retires whichever one is standing when it runs.
- **The panel's dates are Jalali on both sides.** `fa_date()` prints them, and
  `public/assets/js/admin-jalali.js` — loaded from `layouts/admin.blade.php`,
  fingerprinted like admin.css — puts a Persian calendar on the five fields
  you *type* into, which the browser would otherwise draw in the device's own
  calendar. **It hides the real `<input type="date">`, never replaces it**: the
  field keeps its name and its `YYYY-MM-DD`, so nothing on the server knows
  this exists. Add a date field anywhere under `.vp-adm` and it is covered.
  `PanelDatesTest` holds that promise, because a rewrite that swapped the input
  for a text field would look identical and would post a Persian date to a
  parser expecting a Gregorian one.
- The marketplace is at `/vendor` (a vendor's own panel) and under `/admin`
  for the platform's side. **Nothing in it is branch-scoped** — a vendor sells
  across the platform, so those screens sit outside the branch group and use
  `RequirePlatformPermission`. A vendor's money is `ledger_entries`, which is
  append-only: the model throws on update and delete, and a balance is
  `SUM(amount)`, never a column. `php artisan vendor:invite` registers one.
- **Two kinds of promotion, kept apart.** The stepped sale is a price on an
  offer; a discount code is `discount_codes` + `discount_redemptions`, typed
  into the basket, and applies to the branch's own lines only — never to a
  vendor's price. Whether it applies is recomputed on every page and again
  inside the order transaction; nothing about it is stored on the basket.
- **`/admin/front-page` is «مدیریت هوم», and it now owns the hero and the
  sale's switch.** Six bands plus one control, all on `FrontPage::BANDS` and one
  screen. A band with no rows falls back to `config/storefront.php`, which is
  what «پیش‌فرض» means there and what keeps a fresh install looking like the
  design. Two things to know before touching it: **the hero's default is a map
  of slug ⇒ the line above it** where every other band's is a plain list, so
  `slugs()` takes the *keys* for a `captioned` band — read the values and you
  get three eyebrows, none of which is a product, and the deck goes silently
  empty. And **the sale's switch reads its state off the offers, not off a
  setting** — a setting would be a second answer to "is there a sale on?" that
  the front page does not consult. It writes `promotion_*` only, across all
  branches (`acrossAllBranches()`, because no branch is bound on this screen and
  a scoped query with nothing bound correctly returns nothing), and never a
  price. `FrontPageHeroAndSaleTest` holds all of it.
  **It is also the only `/admin` screen built on the shop's `.vp-shop-panel`
  rather than on `.vp-adm-card`, and that is what made it white in the dark
  theme** — «چرا باز این صفحات سفید افتادن». A storefront class carries a
  literal `#FFFFFF` and black-alpha hairlines written before the panel had a
  second theme, so the card stayed white while the ink theme's type went pale
  on it: measured 1.06:1, text nobody can read. `admin.css` (loaded after
  tweaks.css) now redefines `.vp-shop-panel`, `.vp-admin-pick` and the table's
  rules under `[data-theme="ink"]` only — 18.28:1 after, with the light theme
  unchanged to the channel. **The rule to carry forward: an admin screen built
  out of storefront classes is white in the dark panel until somebody says
  otherwise**, and nothing automated notices — there is no dark-theme sweep,
  and this is the second time it has been found by a photograph (see the
  phone's table-cards block in `admin.css` for the first).
  On a phone this screen is the one place `.vp-shop-head` is *not* hidden:
  `.vp-adm-band .vp-shop-head` puts it back, because seven panels of unlabelled
  selects and a pair of «روشن کن»/«خاموش کن» buttons is what hiding it gave.
  The exemption is scoped to that class on purpose — the other panel screens
  have still never been measured narrow.
- **The stepped sale has no end date, and it must not get one by default.**
  «بازه حراج پله ای نباید اوتومات بسته بشه باید همچیزش دستی باشه». `CatalogueSeeder`
  used to open the window `now()->subWeek()` to `now()->addWeeks(3)`; four weeks
  after the shop went up it closed on its own, and since `hasActivePromotion()`
  counts a discount only inside its window, **every offer stopped being a
  promotion in the same minute**. The front page reads «everything discounted»
  for its sale bands, so three of them emptied together and the client
  photographed a home page that went header → category tiles → trust badges:
  «چرا هیروهای سایت حذف شدن؟؟؟!!!». **Nothing had been deleted, no deploy caused
  it, and nothing could go red** — every test seeds its catalogue seconds before
  it renders, so the window is always open in a test. It is a clock, not a code
  path. Both window columns are null now (`scopePromoted()` and
  `hasActivePromotion()` read a column only when it is set, so null is "no
  bound"), the seeder builds none, and
  `stop_the_stepped_sale_closing_itself` cleared the ones already in
  production. A timed campaign is still possible — a date set by hand is still
  obeyed — it is simply not what the shop gets without asking.
  `SteppedSaleIsManualTest` moves the clock a year forward, which is the one
  thing the rest of the suite cannot do.
- **A band that does not print a discount must not be built from one.** The same
  incident: the hero was handed the discounted subset and vanished with it,
  though it prints no price at all — it is three products the shop chose. It
  reads `catalogue()` now; `onSale()` is the subset, and only the two bands that
  write `compare_at_price` into the page may read it (the stepped sale's cards
  and the daily deal — `compare_at_price` is null when nothing is on offer, so
  handing them everything would print a zero in large type rather than fill the
  page). `HeroOutlivesTheSaleTest` holds the line.
- **«برندهای موجود» counts, and the plate and the page behind it are the same
  query.** «هر برند باید تعداد موجودی واقعی در فروشگاه نوشته بشه و وقتی روش
  زده میشه … همه اون موجودی هارو نشون بده» — the four tiles used to print
  ۴۲، ۲۸، ۳۵، ۱۹ out of `placeholders.brand_strip` above a link that has always
  opened `?brand=<slug>`, so the plate and the listing's «X کالا» said different
  things. `HomeController::brands()` counts `Product::listable()` per brand,
  which is the listing's own query, branch-scoped through the offer it asks
  for. **Not a stock sum and not `purchasable()`**: a number that contradicts
  the page it links to is the fault being fixed. A brand this shop lists
  nothing for **has no tile**, so `.vp-brands-row` takes its column count from
  the Laravel page (`--vp-brands-cols`, default 4, floored at 2) and the
  four-tile rendering is unchanged to the pixel. The listing names the brand in
  its heading when exactly one is asked for. `BrandStripCountsTest` holds the
  plate and the bar together — and `theme/make-rtl-page.js` now carries the
  *seeder's* count (۱ per brand), so adding a shoe to `CatalogueSeeder` without
  telling that file turns four tiles red in `check-parity.js`.
- **⛔ The five shoes the shop opened with are DELETED, since 2026-09-21, and
  the reason they were only retired for two weeks was a false belief about a
  foreign key.** «اون پنج کفش راه اندازی لعنتیرو از سایت حذف کن جوری که انگار
  هیچوقت وجود نداااااشتن» — said after a fourth ترب ticket about one of them.
  `delete_the_five_setup_shoes_for_good` deletes the rows; everything that
  points at a product or a variant is `cascadeOnDelete()`, so the categories,
  variants, photographs, movements, offers, shelves, basket lines, wishlist
  rows, placements, reviews and seller offers go with them.
  **The receipt does not.** `order_items.variant_id` is
  `nullable()->constrained()->nullOnDelete()` and the line carries its own
  `product_title`, `sku`, `size_value`, `unit_price`, `quantity` and
  `line_total`, with a CHECK tying the last three. So deleting a shoe nulls one
  column on an invoice and takes nothing else — the schema was built for this
  on day one. The 07 Sept migration's docblock says the opposite («a product
  row that vanishes takes an invoice's line with it»), it was never measured,
  and that one wrong sentence is why these sat on a trading shop for two weeks.
  `TheSetupShoesAreGoneForGoodTest::test_an_invoice_that_bought_one_still_reads`
  is the measurement; read it before trusting any other claim in this file
  about what a delete costs.
  **What goes with the rows is the «دیگر عرضه نمی‌شود» page**, which only
  exists for a product that is still there. Those five are now ordinary unknown
  slugs and `ProductByOldAddress` answers them: four reach the live shoe of
  that make, and `jordan-one-air` is a **404** where it used to be a 200,
  because this shop sells Jordan One in «ساق کوتاه» and «ساق بلند» and the
  address names neither.
  The guard is unchanged — it fires **only where the shop has a catalogue of
  its own** — so `CatalogueSeeder` still builds all five, both copies of the
  home page are still drawn from them, and the suite still renders against
  them. The retirement below is what it replaced and is kept because it ran in
  production first.
- **The five shoes the shop opened with were retired on 2026-09-07.**
  «این موارد اوایل راه اندازی سایت قرار داده شدن برای اینکه سایت خالی نباشه» —
  `CatalogueSeeder`'s five, live since setup day, carrying seeded copy and
  prices nobody chose. `take_the_five_setup_shoes_off_the_shop` **retires**
  them (offers and variants inactive, product archived, `published_at`
  cleared) rather than deleting, because an order that bought one keeps its
  line — and it **leaves the shelf alone**: `branch_inventory` has CHECK
  constraints, so zeroing stock under an order still holding units throws, and
  a migration that throws stops the shop from starting. It fires **only where
  the shop has a catalogue of its own** (`whereNotIn(SLUGS)->exists()`), which
  is the client's own reason read back and is why every test here, and both
  copies of the home page, still render against the five.
  **What it nearly broke is the part worth knowing.** Two bands name products
  in `config/storefront.php` — `front_page.ladder_products` and
  `story_products` — and what they name is those five, so both would have
  looked up slugs the shop no longer lists and drawn *nothing*, with nothing
  going red. `FrontPage::filter()` and the stories composer now fall back to
  their own query when a named list matches nothing at all; a partly stale list
  still narrows. `TheSetupShoesAreOffTheShopTest` holds the bands, not just the
  retirement.
- **A brand is read off the product's name.** `App\Support\Catalogue\BrandByName`,
  `php artisan catalogue:brand` (with `--dry-run`), and
  `read_the_brand_off_every_product_name` for the catalogue that is already
  here — the same shape as `CategoriseByName` and `catalogue:categorise` before
  it. It exists because `basalam:import` writes no `brand_id` and the panel's
  برند select is optional, so the shop's own catalogue belonged to no brand at
  all — invisible until the strip started counting. Two rules carry it:
  **Jordan is tried before Nike** (Air Jordan carries both words and the strip
  draws two tiles), and **«آن» alone is never On** — it is the ordinary word
  for «that», so the brand is read only from «آن رانینگ», «کلادتیلت» or the
  Latin. It only ever fills a blank; a choice made in the panel survives it.
- **A section that is «به‌زودی» looks exactly like one that is open.** Four of
  the eight — «بوت و نیم‌بوت», «ست کیف و کفش», «اکسسوری», «ست ورزشی» — hold no
  products, and `categories.coming_soon` is the flag. **It changes nothing that
  can be seen.** The first version badged the front page's tiles with a gold
  band and greyed the listing's marks; both were rejected outright — «چرا رو
  کارتشون تو صفحه هوم زدی؟؟؟» then «آیکونشون غیره فعال نشه، فقط هرجا کلیک میشه
  پاپاپ کامینگ سون بیاد». So the whole feature is the *click*: one invisible
  `data-vp-soon="<name>"` on the tile, the drawer row and the listing's strip,
  and one script at the foot of every page that catches it and puts up a card.
  **The listener is on `document` in the capture phase and must stay there** —
  the template's mobile-menu plugin binds `stopPropagation` to the drawer and to
  every div in it, so a bubbling listener works everywhere *except* the drawer,
  where the row navigates straight past the card. The `href` is deliberately
  left working: the section's own page says the same sentence in full, which is
  what a middle-click and a visitor with no JavaScript get. The one thing a
  closed section is kept out of is the listing's **filter rail**, where a
  section that cannot narrow anything is a control that does nothing.
  `ComingSoonTest` holds all of it, including that nothing visible ever comes
  back to the tiles. **Do not re-badge anything.**
  «ست ورزشی» was taken off the shop that morning
  (`take_the_sports_set_category_off_the_shop`) and named among these four the
  same afternoon; `mark_the_four_unopened_sections_coming_soon` turns it back
  on rather than editing a migration that has already run in production.
- **`ResolveTenant` and `ResolveAdminTenant` must run before `SubstituteBindings`** — set in
  `bootstrap/app.php`'s priority list. Branch-scoped models fail closed, so a
  binding resolved before the tenant finds nothing and the page 404s for
  everybody. Tests can hide this by leaving a branch bound in the container;
  forget it before the request when testing a page that binds one.
- **The phone drawer's six tiles are how `/about` and `/terms` are reached on a
  telephone at all.** Both pages were in the footer and nowhere else, and the
  footer on the home page is seven thousand pixels down — «من پیدا نکردم تو
  نسخه موبایل مواردی که انجام دادیرو». «اکسسوری» left the drawer to make room
  (`show_in_nav`, the column that had existed since the first migration and had
  never been read — the section keeps its tile, its strip mark and its page),
  and the tile grid went from four to six. Taking either new tile off puts a
  page back out of reach, which is why `PhoneDrawerTest` pins all six by name
  and in order. The long label buys its single line out of the tile's own
  padding below 390, in a rule written **after** the two `max-height` blocks —
  they set `padding` as a shorthand and would otherwise put it back on every
  screen shorter than 730px. Measured: even at 360/375/390/430, two lines and
  still even at 320.
- **There are two floating buttons in that corner, not one**, and they show
  together: `.vp-support-fab` above `.vp-whatsapp`, both toggled by the same
  scroll handler through `querySelectorAll(".vp-whatsapp, .vp-support-fab")`.
  `WhatsAppButtonTest` asserts that selector verbatim, because a hidden default
  plus a JS selector is the one pair nothing else here can see — parity compares
  the two pages against each other, so it stays at zero if both go blank.
- **The phone drawer is invisible to every check we have.** It is parked
  off-screen, so `check-parity.js` cannot see it and `check-overflow.js` cannot
  either — which is how the template's demo menu («About Style 1», ten
  blog-grids) survived the whole port as the only menu a phone visitor gets.
  `PhoneDrawerTest` is what watches it now, including that the static preview
  and the Blade still list the same categories. It is also sized to fit a
  375×667 screen with no scrolling; anything added there has to be measured
  again, because growing past the screen is silent.
- `node theme/check-overflow.js` — loads every page at 390/768/1200/1920 and
  fails if any of them scrolls sideways, naming the outermost element that
  sticks out. The pages after the home page have no pixel baseline to compare
  against, so this checks the one thing that is objectively wrong rather than a
  matter of taste. `VP_LOGIN=email:password` and `VP_PAGES=/a,/b` reach the
  panel.
- **Persian is typed three ways.** `fold_persian()` in PHP and
  `App\Support\Search::fold()` in SQL fold ي/ی, ك/ک, zero-width joiners,
  harakat and both sets of digits to one spelling. Search folds *both* sides;
  folding one and not the other fails for exactly the rows somebody typed on a
  different keyboard, and nobody can see why.
- Preview server:
  `cd download-version && setsid nohup python3 -m http.server 8811 &`
  It dies often; restart it with `setsid` rather than assuming it is up.
- **`.claude/skills/` carries 30 vendored design skills** — `ui-ux-pro-max`,
  `impeccable`, `design-taste-frontend`, eight `gsap-*`, Emil Kowalski's ten,
  and nine `hyperframes-*`.
  They are committed rather than installed as plugins because the container is
  thrown away and the repo is not. `.claude/skills/INSTALL-NOTES.md` says where
  each came from, what was deliberately left out (impeccable's hooks and
  sub-agents, eleven HyperFrames workflows) and how to update them. Every one of
  them hands out taste; this file and `HANDOFF.md` hand out measurements. **When
  the two disagree, the measurement wins** — and `check-parity.js` must still
  print zero afterwards.

## Measure, don't eyeball

Every visual claim in this repo's history was settled by rendering the page in
Chromium and reading pixels, not by looking. Playwright is at
`/opt/node22/lib/node_modules/playwright`, Chromium at
`/opt/pw-browsers/chromium-1194/chrome-linux/chrome`, sharp at
`theme/node_modules/sharp`. Screenshot, take the raw buffer, print the column
or row of values across the thing being argued about. It is faster than a
round trip with the client, and it is the only way most of these questions have
an answer.

---

# Codenames

Problems that have already cost real time. If the client names one of these,
read the entry before touching anything.

## «لبه پنهان» — the hidden edge

**Symptom, in the client's words:** the bottom of the hero card is not
defined; there is a horrible fade under it; extra white seems stuck to the
bottom of the cards. Reported three separate times over one afternoon.

**What it is not.** It is not extra white, not a stray element, not the
neighbouring carousel slides, and not a clipped shadow. Each of those was
investigated and each was a dead end. The last one cost a full change that had
to be reverted.

**What it is.** The pane's tint is `rgba(16,17,17,0.034)`, which composites to
247 on white. Its own lit hairline is white at about half alpha, which reads
250. A drop shadow's value at the element's own edge is roughly half its alpha,
because the other half falls under the element and is clipped away — with an
alpha low enough not to look like a drawn line, that came to 244. So down the
card's foot the page read

```
247 (pane)   250 (lit hairline)   244 (shadow)   … 30px climbing … 255 (page)
```

Four values within a few levels of each other and no step anywhere. The card
dissolved into the page, and the long climb is the "fade". The top edge, which
nobody has ever complained about, does 254 → 247 in a single pixel.

**Why a shadow cannot fix it.** At the edge a soft shadow contributes about two
levels; everything else it does is the fade. Raising the alpha buys the edge
back and immediately puts a hard line under the card, which is where the whole
thread started — the client rejected that too, in the same words ("خطی و تیز").
Removing the shadow does not fix it either: that leaves the white hairline
sitting on the boundary and the edge is still soft. Both were tried.

**The fix.** Draw the edge as an edge.

- The lit hairline stops short of the foot: the `:after` ring's padding is
  `1.4px 1.4px 0`, so the mask draws no band along the bottom.
- The foot is ink: `box-shadow: inset 0 -1.4px 0 rgba(16,17,17,0.07)`, the same
  thickness as the hairline on the other three sides.
- No drop shadow on either pane.

Measured after: card `247 → 234 → 255`, header island `247 → 230 → 255`.
A panel lit from above and resting on a surface is darker where it meets it,
so this is also what the light would do.

Both panes — `.heroSlide6 .hero-inner` and `.th-header .menu-area` — carry it,
and they must stay in step: they are meant to read as one material.

**Do not** put the drop shadow back without re-reading this. If a shadow ever
does return, note that `.th-hero-wrapper` and the swiper are both
`overflow: hidden` and end on the same pixel as the card, so the room for it
has to be made inside the clip (`.heroSlide6` bottom padding, with the same
amount taken off `.feature-area2`'s top padding) — and that room has to be
changed whenever the shadow's reach changes. Getting that wrong is what put a
straight cut across the page 20px under the card.

## «همسایه» — the peeking neighbours

The template gives the hero deck `margin: 0 -36%` and runs two slides to a view,
centred, so the cards either side of the active one show past the page's
margins — 83px of pane on each side, at every width. Ours are six panes of the
same glass rather than the template's six pastels, so they can be mistaken for
a stray panel.

**They are wanted. Cutting them has been undone twice now.** The second time
cost more than the first, because the request that prompted it was about
something else entirely: the client wrote «منوی بالا اضافات داره از ۲ طرف» —
the top *menu* has extra space at both ends — and that was the 120px of dead
space inside the header island, not these panes. The giveaway was in the very
next message, «هدر بالا **هنوز** فضای اضافه داره»: *still*, because the header
had not been touched. When a complaint names a part of the page, take it to
mean that part.

If this ever genuinely is asked for, the change is `slidesPerView: 1` at the 992
and 1200 breakpoints of the hero's `data-slider-options`, the track back to the
page's width with `width: 85%` and `margin-inline: auto` above 992, and
`initialSlide: 1` so the deck still opens on the slide carrying the real
product photograph. Confirm it against the page before writing any of it.

## «گلد سبز» — the green gold

**Symptom, in the client's words:** «رنگ گلد ما گلد زرده چرا از اون گلد سبز
برای آیکونا و دکمه ها استفاده میکنی». Said twice, a round apart, about two
different screens — the first time as «دکمه ادامه هم نباید اون رنگی باشه باید
همرنگ باقی دکمه های سایت باشه».

**There is no green in this palette.** Every gold in `:root` is the same hue,
within half a degree, at the same saturation:

| token | hex | hue | sat | **lightness** |
| --- | --- | --- | --- | --- |
| `--vp-gold-lit` | `#EFC94F` | 45.8° | 83% | **62.4%** |
| `--vp-gold-fill` | `#DAB226` | 46.7° | 71% | **50.2%** |
| `--vp-gold-fill-ink` | `#BB9920` | 46.8° | 71% | **42.9%** |
| `--theme-color` = `--vp-gold` | `#A08119` | 46.2° | 73% | **36.3%** |
| `--vp-gold-ink` | `#8B7217` | 47.1° | 72% | **31.8%** |

What reads as green is **lightness alone**: a dark yellow is olive to the eye.
Nothing about the hue can be adjusted to fix a fill that is simply too dark.

The one real hue in the file is the *previous* gold, `#A47F25` at **42.5°** —
four degrees browner and eight points less saturated. It survives as
`rgba(164,127,37,…)` literals in 30-odd tints that the 2026-08-16 sweep could
not see, because a tint written as raw channels is invisible to a search for a
token. Two of them were on the account page and are now the new gold; the rest
are still there, and they are why some tints on this site look a shade muddier
than others.

**The rule.**

- A **button** — anything filled that gets pressed — is
  `linear-gradient(90deg, var(--vp-gold-fill), var(--vp-gold-lit))` with white
  text and `filter: brightness(1.04)` on hover. That is what `.vp-pick-go`,
  `.vp-cart-go`, `.vp-enter-go` and now `.vp-filter-apply` (nine views),
  `.vp-shop-search button`, `.vp-empty-out`, `.vp-seller-add` and
  `.vp-page.is-on` all carry.
- An **icon glyph** is `var(--vp-gold-fill-ink)` flat, on a tint of
  `rgba(218,178,38,…)` if it needs a chip. That is what the header's three icon
  squares have always been, and it is now what `.vp-acct-door-mark` and
  `.vp-empty-mark` are.
- **The dark golds stay where they are: as text.** `--vp-gold-ink` and
  `--vp-gold-ink-deep` had their lightness solved to hold a measured contrast
  on white (the table in HANDOFF), so repainting a *heading* or a *price* to
  the fill gold trades a legible page for a bright one. Text is not a fill.

**Why this is a codename and not a one-line fix.** The first round fixed the
one button that was complained about and wrote, in the comment above it, that
the filter button «was not asked about». It was asked about the next time the
client opened the site. When a colour is wrong it is wrong everywhere it is
used that way — fix the class, not the screen.

**Two are deliberately still on the dark gold**, both measured, both to be
raised before changing: `.vp-pdp-cut` and `.vp-seller-tag` are white-on-gold
*labels* (5.09:1; on the fill gold white would be 1.9:1, so they would have to
flip to ink), and `.vp-pdp-dot.is-on` is a 3px indicator bar on white, where
the fill gold reads 2.0:1 and disappears.

## «قالب قبلی» — the template comes back

**Symptom, in the client's words:** «چرا الان دوباره وقتی سایت داشت آپدیت میشد
برای چند لحظه اینارو نمایش داد؟؟؟؟!!!!» — two photographs of a phone taken
during a deploy, showing this shop's own photographs and Persian laid out as
somebody else's template: a mint-green hero, red headings and buttons, the
header's logo and icons in a bare column, the five story rings printed as five
loose «٪۳۰»s.

Read literally, it is the previous session's promise broken — every trace of
the Erna template removed, and here it is again. It is not that. Nothing in the
markup went back.

**What it is.** The page is the template's stylesheet with `tweaks.css` on top
of it, and they are two files. `style.rtl.css` styles this page *completely* on
its own — that is what a ThemeForest template is — and `tweaks.css` is the
644KB that turns it into this shop. Lose the second one and the browser does
not stop: it paints the first. The mint is the template's own
`#D3FBD9` on `.heroSlide6 .swiper-slide:nth-child(3)`.

**Why a deploy is when it happens.** Liara replaces the container, and for the
seconds either side of the swap a request can be answered by nothing. The
returning visitor's other six stylesheets come off their own disk and cannot
fail. `tweaks.css` is fingerprinted with the md5 of its contents, so a deploy
that touched it changed its URL: the one file the whole appearance lives in is
also the one file guaranteed to need the network, at the one moment the network
is not there. Nothing goes red — the run is green, the HTML is right, and the
failure is entirely in which of eight requests got dropped.

**The fix — the design signs itself, and nothing paints unsigned.**

- `tweaks.css` ends with `:root { --vp-design: ok }`. It cannot be read unless
  the whole file arrived.
- The head, after the last `<link>`, asks the computed style for it. A script
  there runs only once every stylesheet above it has finished — loaded or
  failed — and before `<body>` is parsed, so the answer is decisive and nothing
  has been painted yet. Missing: hide the document, reload once 1.2s later
  (the window is seconds wide, so the reload usually lands on a served file),
  and if it is missing again say «سایت در حال به‌روزرسانی است» on a plain white
  panel that needs no stylesheet to draw.

Measured with the stylesheet aborted in Chromium: dead — hidden, one reload,
then the notice; dropped once then served — the correct page, no notice;
served — visible, one load, nothing added. `check-parity.js` still prints zero,
because a page whose CSS arrives opens the gate and never touches the document.

**Do not** append rules below the signature in `tweaks.css`, and do not move
the gate above the `<link>`s — either one leaves it vouching for a file it has
not read to the end. `DesignGateTest` holds both, plus the gate's presence in
all three shells, because every other check we have renders a page whose CSS
was served and so can never see this.

**The deeper thing this does not fix:** the template's stylesheet is still the
foundation of the page, 648KB of it, and removing it is not a tidy-up — the
markup's `th-*`, the grid, the swiper skins and the icons are all its. The gate
means it can no longer be *seen*. If the client asks again for every trace to
be gone, that is the conversation: the base layer stays, and what it costs to
change that is a rebuild of the page's CSS from nothing.
