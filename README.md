# Clubs Coach

Reviews Pro Clubs matches like a scout: what you did, why it mattered, what to do next time and which button. Plain PHP, MySQL and Bootstrap 5. No framework, no build step.

Installed at `/Applications/XAMPP/xamppfiles/htdocs/2027/clubs-coach/`, opened at `http://localhost/2027/clubs-coach/`.

## Get it running

1. Start Apache and MySQL in XAMPP.
2. Copy `config.sample.php` to `config.php` (skip this if you already have one). In Terminal: `brew install ffmpeg yt-dlp python`
3. Get a free key at aistudio.google.com/apikey and put it in `GEMINI_KEY` in `config.php`. Don't paste it in a chat. Or run your own model instead: see `models/README.md`.
4. Open `setup.php`. Everything marked Needed must say Ready, then press **Test the AI with a short clip**.
5. Optional: add mail settings in `config.php` to switch on emails.

The database and tables make themselves, and update themselves after an update.

## First real test, in this order

1. A 2 to 3 minute clip with a few calls in it. Check names were matched to the right arrows.
2. Watch every "wrong" moment. Press Disagree on unfair ones and note why.
3. Check the arrows start at the right player.
4. Then one full match. Then a live session.

Don't judge it on live first. Live uses the same eyes, so fix the reading on a clip.

## How a review works

`index.php` > `upload.php` (5MB pieces) > `start.php` (checks, saves) > `worker.php` (background) > `report.php`

1. **Watch.** The video is cut into 60 second pieces at 4 frames a second, sound removed. Gemini logs every action: who, what, outcome, how many opponents were close, whether someone was free, and rough positions.
2. **Second look.** The best and worst moments for each player are checked again on 5 still frames. Anything not confirmed, or under 55% sure, is dropped. At most 3 fixes and 3 good moments each.
3. **Count.** PHP works out all the stats from the log. The AI never makes up the numbers.
4. **Write up.** Gemini turns the facts into a report: rating, strengths, one target, one drill.
5. **Tidy.** The full video is deleted. Screenshots and 8 second clips stay.

Every AI answer is saved as it goes. If it stops, **Carry on** picks up where it left off.

### Rules it follows
- Humans have a coloured arrow. White arrow means AI and is never reviewed, but AI passes count in the team numbers.
- Players are matched on arrow, name, shirt number and position together.
- A call is bad if it was never on: crowded, nowhere near the ball, blocked lane, or a teammate was in a better spot. The advice is then simply "don't call".
- Each player is judged for his position.
- Honest, never insulting.
- Buttons come from a fixed list (`BUTTONS` in `inc/app.php`), so the AI can't invent one.
- A target must always beat today's number, and the next match checks it.
- Something you disagreed with is left out of the PDF, HTML and email, and needs strong evidence to come up again.

## Squads and logins

- One-off reviews need no login. A login is for history, formation advice and live.
- One squad per account. People join by invite link, then press "That's me" on their player.
- New names typed in a review are added to the squad.
- Squads can't see each other. Report links are long and random, but anyone given one can open it.
- Taking a player off keeps his history.
- 8 wrong passwords locks that account for 15 minutes. Resets go by email, so they need mail settings.

## Formation advice (`inc/formation.php`)

Tries 13 formations and every seating of the ticked players. Score out of 100:

- 60%: how well each player suits his slot (chosen position, ratings by position, where he really plays, the skills that role needs). Small samples count for less.
- 20%: how close the real players are, so they can link up.
- 20%: cover, if you lose it in midfield a lot or let in more than you score.
- A small bonus or penalty for your points per game in that shape.

It's a rough read under 5 matches each, and the page says so.

## Pro builder (`inc/builds.php`, `data/fc27-builds.json`)

- FC 27, all 13 archetypes: starting value, cap and price tier for every attribute, plus 39 specializations.
- Numbers came from proclubshq.com, pro11.net and clubsmeta.com on 27 December 2026. All 426 cost checks matched, including 39 unlock costs from the second site.
- It spends points one at a time on whatever gives most for its price. `BUILD_NEEDS` says what matters per position. Those weights are our judgement, so change them if they feel off.
- With 2 or more matches it can lean the build towards what the player's matches show.
- If EA changes prices, edit the JSON. `prices` is cost per point by tier, `attributes` is `[tier, start, cap]`.
- Before selling this or opening it to the public, ask those sites or collect the numbers from the game.

The page also covers:
- **PlayStyles:** all 36, unlocked live as numbers change. It buys the ones that suit the position first, in up to 45% of the points, then spends the rest.
- **Run type and body:** Explosive, Controlled or Lengthy, and what height and weight do in a match. EA hasn't published these, they're measured by the community. Lengthy uses 185cm, because 183 to 184 is uncertain.
- **Saved builds:** pick a new level later and it plans only the new points, never lowering what's bought.

## Deeper analysis (`analysis/insights.py`, `inc/insights.php`)

Python reads every logged action for the squad and writes one JSON row to the `insights` table. PHP does all the MySQL. It uses only what comes with Python, and the site works without it. It runs after every review.

- **Danger added:** each pitch zone has a chance of leading to a goal, based on distance, angle and what your squad does from there. Moving it somewhere better scores, losing it costs what you had plus what they gain. It's the idea analysts call expected threat.
- **What's costing him most:** every loss is filed under one cause and weighted by where it was and what it led to.
- **Is he getting better:** latest third of matches against the rest, with the odds it's real and not luck. Says "too early" until there's enough.
- **Likely range:** small samples are pulled towards the squad's normal, so one good clip doesn't look like genius.
- **Partnerships, tiring late on, playing style.**

## Decision trainer (`train.php`)

Moments from your own matches stop at the decision and ask what you'd do. Right answers come back after 1, 3, 7, 16 then 35 days. Wrong ones come straight back. "Right first time" only counts the first go, so it can't be gamed by repeating.

## Checking against EA (`ea.php`)

EA has no official open data. Its Clubs site shows your last 10 matches, and blocks automated tools, so we don't fetch it. You open the page yourself, copy it and paste it in. Reviews with the same score and time link up by themselves, and the report shows our counts next to EA's. That's the best measure of how well the AI is reading matches.

The more moments a squad disagrees with, the surer the AI has to be before it shows one (from 20 moments on).

## Tests

`php tests/run.php` runs over 800 checks on the logic, with no database or network. Run it after any change.

## Privacy

Anyone can delete a match from the squad page, or their own account. The last person to leave takes the squad's data with them. If you open this to the public you'll need a privacy policy: it handles emails and video, and sends video to Google.

## Live (`live.php`, `live_worker.php`, `inc/match_finder.php`)

- Records the YouTube stream in 60 second pieces and sends each to Gemini, so tips are about 2 minutes behind.
- **A match starts** on a kick-off, on the match clock jumping back, or if it joins during play.
- **A match ends** on full time, on a new kick-off, or after 4 pieces in a row with no play (a disconnect).
- Anything under 100 seconds is ignored as a false start.
- Each match becomes a normal review and is emailed to everyone on the list, one email each.
- It reuses what it saw live, so only the second look and write up are left.
- One live session per squad, 6 hours at most. The computer must stay awake: run `caffeinate -d` in Terminal.

## Limits

- Gemini requests: a 15 minute match is about 15, plus 1 per player, plus 1. Live is about 60 an hour.
- Free limits depend on the account and are shown in Google AI Studio. The daily one resets at midnight Pacific, 8am in the UK.
- To use fewer: raise `SCAN_SECONDS` to 90, or lower `SCAN_FPS` to 2 (misses quick play).
- On the free plan Google can use what you send to improve its products.
- `DAILY_REVIEWS` caps uploads for the whole site. Live matches don't count towards it.

## Letting your mates use it

`localhost` only works on your Mac. Two ways to share it:

1. **Your Mac plus a tunnel** (free). Something like Cloudflare Tunnel gives your Mac a web address. It only works while the Mac is on.
2. **A small server.** It needs PHP 8.1 or newer, `exec` switched on, ffmpeg and yt-dlp. Most basic shared hosting blocks these, so it has to be a VPS.

### The live site

GitHub holds the code. These never go to GitHub, so they have to be made on the server once:

1. `config.php`: copy `config.sample.php`, then fill in the database lines, `APP_URL` (the https address), `SETUP_KEY` (make one up, 12 characters or more) and either the Gemini key or `AI = 'local'`.
2. The AI model files in `models/live/`, only if you run your own.
3. Open `setup.php` on the live site, type the setup key, and fix anything marked Needed.

Updating the site from GitHub leaves `config.php`, the model and saved reviews alone, as long as it's a normal pull and not a wipe and re-upload.

Either way, first: set `APP_URL`, give MySQL a real password, use https and check `.htaccess` files are working (`inc/app.php` must show Forbidden).

## Known limits

- It can only judge what's on camera. A wide camera and a visible radar make positions much better.
- YouTube: Unlisted or Public only, your own videos.
- PlayStation links only work if they open without a sign in.
- Arrows are placed by the AI, so some will be slightly off.
- Tested with stand-in AI answers and a fake stream. Real footage is the next step.

## If something goes wrong

- `setup.php` first, then `storage/worker.log`.
- Stuck review: open it and press Carry on.
- "Can't reach the database": start MySQL in XAMPP.
- YouTube stopped working: `brew upgrade yt-dlp`

## Files

| File | Job |
|---|---|
| `config.php` | The only file you need to edit. Never goes to GitHub. `config.sample.php` is the blank copy |
| `models/` | Your own AI model, if you use one. The big files never go to GitHub |
| `inc/ai.php` | The AI calls (Gemini or your own model) and all the wording it's given. Tune the scouting here |
| `inc/stats.php` | Counts the stats, picks the moments |
| `inc/draw.php` | Arrows on screenshots |
| `inc/export.php` | PDF, HTML and email |
| `inc/schema.php` | Database tables |
| `inc/auth.php` | Logins |
| `inc/view.php` | Page header, pitch, player rows, buttons |

Tables: `reviews`, `players`, `moments`, `squads`, `squad_players`, `users`, `lives`, `live_feed`, `events`, `insights`, `answers`, `builds`, `ea_matches`.

## Ideas for later

In rough order of value: a check of the AI on 10 real matches marked by hand, scouting the next opponent, squad seasons and awards, notifications when a review is ready, a hosted version with paid plans.
