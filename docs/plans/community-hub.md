# Community (Meta) Hub — plan

Status: **planned, decisions made, not started** (updated 2026-11-28). A hub and event centre for a local scene or "meta": a shop, a city, a club, an online group. It has a page, a calendar, events, members and notifications, and ties into the Tournament Tracker, the Game Tracker, Crew Builder and Discord.

## 1. Why

Today the site is per-person (crews, collection, games) and per-event (a tournament). Nothing says "these 40 people play in Denver" or "this is our Tuesday league". As a result:

- An organizer re-announces every event to the same people, by hand.
- Players find events through the public list, which is global and unfiltered.
- A league (`TournamentSeries`) groups one organizer's events, but it is not a place people belong to.
- Local metas cannot see their own trends (which factions and masters their scene plays).

A Community is the missing middle layer: **people ↔ community ↔ events**.

## 2. What already exists to build on

| Piece | Where | Reuse |
|---|---|---|
| Leagues | `TournamentSeries`, `SeriesStandings` | A community can own several leagues; the leaderboard exists |
| Tournaments, RSVPs, waitlist | `Tournament`, `TournamentRsvp`, `InstantSignup` | Events a community hosts are tournaments with a `community_id` |
| Unlisted events, start time and zone | `tournaments.is_unlisted`, `start_time`, `timezone` (PR #349) | Private-community events are unlisted; reminders and calendars use the start time |
| Calendar file | `TournamentCalendarController` (timed `.ics`) | A per-community calendar feed (subscribe URL) |
| Notifications | `app/Notifications/Tournament/*` (database + broadcast) | Same channels, plus web push and preferences |
| Discord | `Services/Discord/TournamentDiscord`, `NewsBroadcast`, V1 API | Community webhook and bot commands |
| Friends | `Friendship` | "Friends in this community", suggested members |
| Creator hub | `Channel` / `Transmission` (Aethervox) | Public group page with owners; a community can link channels |
| Insights | `OrganizerInsights`, `EventInsights` | Scope the same analytics to a community |
| Roles and permissions | Spatie, `TournamentPolicy`, the authorization sweep test | Community roles reuse the owner/organizer/scorer shape; copy the sweep test |
| Score-history pattern | `TournamentGameEvent` | Moderator audit log |

## 3. Decisions

- **Who can create:** anyone signed in, with limits (see gaps). A person can belong to any number of communities.
- **What a community is:** a fixed `CommunityTypeEnum` (follows the usual enum conventions). The type is a label for browsing and filtering and does not gate features. Free-form tags sit alongside it. Types:
  - **Shop**: a store. Eligible for verification.
  - **Club**: a regular in-person group with members and a schedule.
  - **Community**: a local or regional scene (a city or area).
  - **Online**: a Discord or other online-only group.
  - **Convention**: a convention or recurring big event.
  - **Venue**: a library, school, café or hall that hosts play.
  - **Creator**: a podcast, stream or blog crew (can link its Aethervox channel).
  - **Misc**: anything else.
- **Visibility:** **public** communities are searchable by name, tag, game, and by **postal code and distance**. **Private** communities are hidden from search and the directory and need an **invite**.
- **Invites to a private community:** an owner setting (`invite_policy`): owner only, moderators, or any member.
- **Postal codes:** all countries, from an imported dataset.
- **Verified shops at launch:** a Shop owner submits a claim, a moderator approves, and an unverified Shop says so on its page. Launch benefits: badge, shop-finder ranking, structured data, branded page, higher limits (section 6).
- **Email verification:** added as part of this work (Phase 0), and required to create or report in a community.
- **Who moderates the site side:** `super_admin`, or any user holding a new `moderate_communities` permission (Spatie). Community owners and moderators handle their own community.
- **Retention:** reports, bans and the moderator audit log are kept 12 months, then pruned by a scheduled job.
- **Notifications:** in-app and **web push** first. Email later, if at all.
- **Moderation:** reporting and banning are in the first release.
- **Discord bot:** can read communities and create events, through per-community grants.
- **Payments:** none. The site does not handle, track or link payments; an event's free-text notes may say "entry $10 at the door" and that is all. No payment fields.
- **Name:** "Community" in the UI; "meta" is the stats word. Add to `docs/terminology.md`.
- **Feature flag:** ships behind a flag like Campaign (404 until ready).

## 4. Roles

Owner, moderator, organizer (creates events and leagues under the community), member, and follower (gets updates without joining; public communities only). Private communities have no followers.

## 5. Phases

### Phase 0: foundations (before any community code)
- **Email verification** (Laravel's `MustVerifyEmail`): enforce for creating a community, reporting and inviting; existing users are prompted, not locked out of the rest of the site.
- **Notification preferences store** and a **web push channel**, built once and shared with tournaments.
- **`moderate_communities` permission** and an admin moderation area skeleton.
- Prune job pattern for 12-month retention.

### Phase 1: the hub (first slice)
- `communities`, `community_members`: create, edit, join and leave, request-to-join with approval, many memberships per user.
- **Invites** for private communities: personal invites (accept or decline) and revocable, expiring, use-limited links, governed by `invite_policy`.
- **Reports and bans** from day one: any member can report a community, post or member; moderators get a queue; owners and moderators can ban (blocks rejoin) and remove; site admins see community reports and can suspend a community. A ban has an appeal path.
- **Postal-code search** (GeoNames import, see gaps) with radius, plus name, tag, game and type filters.
- **Public page:** about, type, location, game system, member count, upcoming and past events, links, verified badge.
- **Events:** a tournament can be created or attached under a community. Private-community events are forced unlisted.
- **Calendar:** month and list views, and a subscribable `.ics` feed.
- **Shop verification:** claim flow and admin review queue.
- Help topic, terminology entry, an authorization sweep test for every community route, and a browser flow.

### Phase 2: notifications and communication
- **Web push** through the existing service worker: VAPID keys, a subscription table per device, an opt-in asked after the user joins a community (never on page load), easy opt-out, pruning of dead subscriptions. Delivered as a Laravel notification channel, so tournament notifications can use it too.
- **Preferences** per community (new event, reminders, announcements, round paired) and per channel (in-app, push), with per-community mute and quiet hours. The same screen later serves tournament notifications.
- **Announcements:** moderators post; members see them on the page and in notifications. Rate limited and queued on Horizon.
- **Event reminders** (day before, hour before) using the tournament start time.
- **Discord:** a community webhook for new events, announcements and results.
- **Bot grants:** owner links the bot, picks actions (read, create event, post announcement), can revoke; every bot action is logged.

### Phase 3: events beyond tournaments
- Lightweight event types: game night, league night, painting day, demo day, trade or sale meetup, with RSVP, capacity, location and notes.
- Recurring events with exceptions.
- Check-in and attendance (feeds "regulars" and leaderboards).
- Venue records (address, tables, hours), reusable across events, with a map link.

### Phase 4: the meta view
- Community stats: factions and masters played, win rates, popular schemes and strategies, attendance trend (`OrganizerInsights` scoped by community).
- Leaderboards across events: season ladders, streaks, most improved.
- Community crew library: members share crews to a community-only list, with permission.
- Season-end meta reports as a page and an image.

### Phase 5: growth and ecosystem
- Community house rules and rulesets pinned on the page.
- Linked communities (a region of shops), travel events, inter-community leagues.
- Open API and more bot commands (`/events`, `/next`).

## 6. Verified Shop benefits (ideas)

Keep these about trust and usefulness, not pay-for-play, so the badge stays meaningful. Nothing here costs money at launch.

- **Badge** on the page, in search results and on every event the shop hosts ("Hosted at [shop]").
- **Shop finder:** appears in a "Find a shop" filter and map view, and ranks above unverified shops for the same distance.
- **Structured data:** LocalBusiness JSON-LD (address, hours, link) so search engines show it properly.
- **Branded page:** logo, banner, opening hours, directions and a link to their store.
- **Higher limits:** more events per month, more announcements per week, more staff seats.
- **Official event label:** events at a verified shop show as in-person at a real address (helps trust and attendance).
- **Analytics:** attendance and meta insights for the shop's own events.
- **Embeddable widget:** the shop's next events on its own website.
- **Early access:** first to try new community features.
- **Priority review:** reports and appeals about a verified shop reach admins first; spoofing a verified shop is a ban offence.
- **Possible later:** sponsored prize support, a "featured shop" slot rotated fairly, or a paid tier (a deliberate decision, not a launch item).

Rules: verification can be revoked (closure, sold, misuse), is re-checked yearly, and a shop can have one verified community per physical location.

## 7. Idea bank

**Discovery:** a map of communities; "near me" by region; suggestions from a user's collection and factions; an "events this weekend" page across all communities; featured communities; embeddable widgets.

**Members and social:** per-community profiles (play history, favourite faction, painted/ready); a "looking for a game" board; teams inside a community; badges (first event, host, painter); "I can teach" and "I'm learning" flags to welcome newcomers.

**Events and organizing:** templates and copy-forward for all event types; co-hosting between communities; volunteer slots (judge, setup, scorekeeper); "still coming?" reminders that free seats; waitlist promotion across a series; carpool and who-is-coming lists; prize and raffle tracking.

**Tournament ties:** a leaderboard across a community's tournaments and leagues; default ruleset, scoring, table count and terrain notes per community applied to new events; a roster list for quick pairing and instant sign-up; a results feed posted to Discord; a hall of fame of past champions and winning crews.

**Game Tracker and Crew Builder ties:** logged games between members roll into community stats; seasonal challenges ("beat three factions"); share a crew to a community or event.

**Moderation and safety:** code of conduct shown at join; required acceptance for events; moderator audit log; mute within a community.

**Admin and ops:** feature, suspend or merge communities; owner data export; ownership transfer and an inactive-owner rule.

## 8. Data model sketch

- `communities`: id, uuid, slug, name, description, type (`CommunityTypeEnum`), game_system, visibility (`public|private`), join_policy (`open|request`; private is invite-only), invite_policy (`owner|moderators|members`), postal_code, country, rounded lat/lng, place name, tags json, links json, discord_webhook_url (encrypted), is_verified, verified_at, verified_by, created_by, suspended_at.
- `community_members`: community_id, user_id, role, status (`active|pending|banned`), joined_at, invited_by, notification_prefs json. Unique (community, user).
- `community_invites`: community_id, invited_user_id or hashed token, created_by, expires_at, max_uses, uses, revoked_at.
- `community_reports`: reporter_id, subject (morph: community, post, member), reason, note, status, handled_by, outcome. `community_bans`: community_id, user_id, by, reason, appeal status, created_at.
- `community_events` (Phase 3), or `tournaments.community_id` for tournaments.
- `community_posts`: community_id, author_id, body, pinned_at. `community_venues`: name, address, notes, optional coordinates.
- `community_shop_claims`: community_id, evidence, status, reviewed_by, reviewed_at.
- `community_bot_grants`: community_id, discord_guild_id, actions json, revoked_at. `community_audit_log`: community_id, actor, action, subject, created_at.
- `notification_preferences`: user_id, scope (community id or null), type, channel, muted_until, quiet_hours json (shared with tournaments).
- `push_subscriptions`: user_id, endpoint, keys, user_agent, last_used_at (shared with tournament notifications).
- `postal_codes`: country, code, lat, lng, place.

## 9. Gaps, risks and issues, with solutions

Each item lists the problem and the planned solution. **Phase** says when it lands.

### Things that must exist first, or alongside
| # | Problem | Solution | Phase |
|---|---|---|---|
| 1 | Email verification is not enforced, but protections depend on it | Add `MustVerifyEmail`. Gate create, report and invite on a verified email; send a verification mail on sign-up and a "resend" on the gate. Existing accounts get a banner and a grace period (for example 30 days) before the gate applies to them; accounts that signed up through a provider that proves the email are marked verified. Test the gate on every community route | 0 |
| 2 | No shared notification preferences | One `notification_preferences` table (user, scope, type, channel, muted_until, quiet hours); the tournament notifications read it too, so audit item J2 is solved once. Defaults are conservative (in-app on, push off until opted in) | 0, 2 |
| 3 | A moderation queue needs people and screens | `moderate_communities` permission plus `super_admin`; an admin "Communities" area with Reports, Shop claims and Appeals queues, each with open/claimed/resolved states, a note field and a message back to the reporter. A dashboard badge shows open counts. Anyone with the permission is notified of new items (in-app, throttled to a digest if busy). Audit-log every action | 0, 1 |
| 4 | Server migration clashes | Do not cut servers in the middle of Phase 2 (push and the postal import). Order: server migration first, then Phase 0. If the order flips, add web push and the import to the migration checklist (VAPID keys in `.env`, the new queue, the GeoNames table) | scheduling |

### Abuse and trust
| # | Problem | Solution | Phase |
|---|---|---|---|
| 5 | Open creation: spam and squatting | Verified email required; max 3 communities per account and 2 per day; accounts under 24 hours old cannot create a public community; name rules (length, no URLs, a reserved list for brand and site names, similarity check against existing names and verified shops); `throttle` on create; new public communities appear in the directory only after the owner has one other member or after a day, whichever first; "report: impersonation" is a report reason | 1 |
| 6 | Report brigading and harassment | Reports need a reason and are throttled per user (for example 10 a day); one open report per user per subject; reporter identity is hidden from the reported party and community moderators (only site moderators see it); repeat bad-faith reporters lose reporting ability; a written conduct policy page; hate, threats and safety reports are marked "urgent" and sort first | 1 |
| 7 | Minors | No direct messages, no free-form profile photos in communities, no public member lists by default, no precise locations. Show a "keep it friendly, report anything" notice at join. Owners cannot export member emails. A policy line for under-13s consistent with the site terms | 1 |
| 8 | Impersonating a shop or person | Verification needs evidence: a code placed on the shop's own website, or a reply from the contact listed on their public site. A moderator checks it. The badge shows the date verified, is re-checked yearly, and is revoked on closure or misuse. Unverified Shops carry a visible "not verified" note. Name and similarity rules from item 5 | 1 |
| 9 | Invite link leaks | Links are hashed in the database, expiring (default 7 days), use-limited, revocable in one click, and show moderators who joined through which link. `invite_policy` decides who can create them; "any member" is capped (for example 10 active invites each). Banned users cannot use any link | 1 |

### Privacy, legal and data
| # | Problem | Solution | Phase |
|---|---|---|---|
| 10 | Location privacy | Store country, postal code and a point rounded to 2 decimals (about 1 km); show the place name, never coordinates. A street address exists only on a Venue the owner adds on purpose. Private communities hide the member list from non-members; every member can hide themselves from public lists. Directory results show distance in bands ("about 5 km"), not exact figures | 1 |
| 11 | GeoNames licence and coverage | CC BY 4.0: show "Postal data by GeoNames" in the footer of the directory and in the terms. An `artisan postal:import` command downloads, validates and loads the data into a staging table, then swaps it in; scheduled quarterly; failures alert admins. Missing country or code: the owner picks a city (a city list from GeoNames `cities15000`) instead, so every country has a path. Normalise per country (UK outward code, Canada first three characters, Ireland routing key, spaces and case) with a table-driven test of a few real codes each | 1 |
| 12 | Terms, privacy and takedown | Add user-generated-content, moderation and ban wording to the terms; a takedown contact (email) for copyright and defamation; a "Report this" link on every community page; documented data export and deletion on request. Have the text reviewed before launch | 1 |
| 13 | Account deletion | Owner deletes account: ownership transfers to the longest-serving moderator or organizer; if none, the community is archived (hidden, restorable by a site moderator for 30 days, then deleted). A deleted member's posts show "former member"; a deleted reporter's reports stay (identity removed). Bans stay by user id so a deleted account cannot silently evade one | 1 |
| 14 | Uploaded images (logos, banners) | Reuse the site's image checks (type, size, re-encode); a "report image" reason; new images on unverified communities are fine, but a moderator can remove and ban an upload; alt text field; no animated or remote-hosted images | 1 |
| 15 | Retention | Reports, bans and the audit log are kept 12 months, then a scheduled job prunes them (resolved reports first). A ban survives as a bare "banned user id" row for the life of the community so it still blocks rejoining. Document it in the privacy text | 0 |

### Product and technical
| # | Problem | Solution | Phase |
|---|---|---|---|
| 16 | Web push on iOS | Only a Home-Screen web app gets push on iOS 16.4+. Treat in-app as the baseline; show an "Add to Home Screen" hint on iOS before the push prompt; ask for permission after the user joins a community, never on first visit; handle denied permission quietly; remember the choice | 2 |
| 17 | Notification fan-out | Announcements dispatch one queued job that chunks recipients (for example 200) onto a dedicated `notifications` Horizon queue; per-community daily caps (for example 3 announcements); quiet hours respected by delaying push, not dropping it; dead push subscriptions (HTTP 404/410) are deleted on first failure; monitor queue depth and failures | 2 |
| 18 | Radius search performance | Index (country, rounded lat, rounded lng); the query uses a bounding box and then a haversine distance sort; page the results; cache the postal lookup. Move to MySQL spatial columns only if the directory outgrows it. Add a query-count test and use `docs/performance.md` profiling | 1 |
| 19 | Search quality and gaming | Rank by recent activity (events in the last 90 days, active members) and distance; ignore member counts that came from invite floods (count only active members who joined 24 hours or more ago); tag limits; an admin merge tool and suspend; report reason "duplicate or fake" | 1 |
| 20 | Time zones | Events store the local start and the IANA zone (already done for tournaments); reminders and the `.ics` feed use it; pages show the event's local time with the zone name; the viewer's zone shows as a secondary line when different | 2, 3 |
| 21 | Tournament coupling | Only an organizer of the tournament who is also an organizer (or owner) of the community may attach it. Events in a private community are forced unlisted and excluded from the sitemap, public list and calendar feeds; the calendar feed of a private community needs a per-member secret token. Banning an organizer does not orphan events: the owner can reassign. Cover it with tests that check the public list, sitemap, search and feeds | 1 |
| 22 | SEO and SSR | Public pages: `SeoHead`, Event and LocalBusiness JSON-LD for verified shops, canonical URLs and sitemap entries. Private and suspended: `noindex` and no sitemap entry, and the page shows a stub to non-members. Add an SSR check for the new pages (SSR 500s are invisible to the test suite; see `docs/ssr.md`) | 1 |
| 23 | Overlap with Aethervox channels | A Creator community can link one or more Channels; the Channel stays the source for transmissions and the community only shows them. No duplicate content, no migration of existing channels | 1, 5 |
| 24 | Scope creep into a forum | Phase 1 has no threads or comments; communication is announcements (moderators only) and the Discord link. Revisit only if members ask and moderation capacity exists | all |
| 25 | Bot grants | Per-community grant row with a scoped token (hashed), listed actions, a Discord guild id check, rate limits, instant revoke, and every bot action in the audit log with "via bot". The V1 API checks the grant on every call, not just at link time | 2 |
| 26 | Cost and operations | Add admin dashboard tiles: open reports, queue depth, failed pushes, communities created today, import age. Alert when the report backlog passes a threshold or push failures spike. Budget the postal import and Horizon load in `docs/performance.md` | 2 |
| 27 | Language and names | English UI only at launch; the data is international, so use UTF-8 collation, test non-ASCII names, slugs (transliterate with a fallback to an id), RTL names in lists and postal codes with letters | 1 |
| 28 | Testing | A route authorization sweep (like `AuthorizationSweepTest`) for every community route as guest, non-member, member, moderator, owner, banned and unverified user; feature tests per rule; tests that private data never reaches a public payload (like `PublicPayloadPrivacyTest`); browser flows for join, invite, report, ban, shop claim; load checks on directory search and fan-out | all |
| 29 | Payments | None. No fee, price or payment-link fields; free-text event notes only. Terms say the site does not handle payments | n/a |

## 10. Decisions resolved

1. **Payments:** none.
2. **Verified benefits at launch:** badge, shop-finder ranking, structured data, branded page, higher limits.
3. **Email verification:** added in Phase 0.
4. **Moderation staffing:** `super_admin` or users with `moderate_communities`.
5. **Retention:** 12 months for reports, bans and audit logs.

Still open (small): the exact numbers in the solutions (community caps, invite limits, announcement caps, the verification grace period) should be confirmed before launch; the names are placeholders until you approve them.

## 11. Suggested first slice

Phase 0 first (email verification, the shared notification preferences store and push channel, the moderation permission). Then Communities (public and private, with a type) + members + invites + reports and bans + zip search (GeoNames import) + shop verification + a public page + attaching existing tournaments + a calendar feed, behind a feature flag. Web push follows straight after, as Phase 2. It reuses most of what exists and shows quickly whether organizers want it before building event types, reminders and meta stats.
