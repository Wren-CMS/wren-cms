# Changelog

## 1.17.0 "Felix" — 23 December 2026

- New: article lists can show a small picture beside each article's
  summary. The picture is the article's Share image, or
  failing that the first picture in its text; articles with neither show
  just their text, as before. It's cropped to a tidy 4:3 and links to the
  article
- An article whose summary already holds a picture shows that picture
  rather than a second one
- New setting, "Pictures in article lists": on the right, on the left, or
  none. Starter packs can set it too, with `list_thumbs`
- Upgrading changes nothing: on existing sites the setting starts at None,
  so article lists look exactly as before until you turn pictures on. New
  sites start with pictures on the right
- On narrow screens the picture is smaller and the text wraps beneath it
- Theme authors: the picture is `a.post-thumb`, and its article gets the
  classes `has-thumb` and `thumb-right` or `thumb-left`. Wren's default
  styling for it is easily overridden

## 1.16.0 "Nigricapillus" — 20 December 2026

- New: the article list is now a page. Tick "Show the article list on this
  page" on any page and the latest articles appear below its text. Its
  name, address, menu position and dropdown are set in the page editor like
  any other page, it can have its own introduction, and it can even be the
  homepage. Only one page can show the list; ticking it on another page
  moves it there
- The three "Articles page" fields have gone from Settings, which now just
  says where articles are listed
- A page-first site with no article list page shows no articles link in
  the menu, so a site without articles no longer has an empty Blog page
- Pages nested under the homepage now appear in a dropdown under Home,
  instead of being moved up to the top of the menu
- Upgrading: a page-first site that has articles gets its articles page made
  automatically, with the same name, address and menu position as before,
  so nothing visible changes. A site with no articles gets none. Sites whose
  homepage lists the articles are unchanged
- Starter packs that still describe the articles page in their settings
  keep working: installing one creates the list page for you


## 1.15.0 "Leucophrys" — 14 December 2026

- New: each article now ends with links to the next older and next newer
  article, showing their titles, so readers can move through your articles
  in date order. Articles hidden from search engines, drafts and scheduled
  articles are never linked this way
- The links come with a simple layout that any theme can restyle: they're
  in `<nav class="post-nav">`, with `a.prev` and `a.next`. The built-in
  theme styles them to match


## 1.14.0 "Fasciatus" — 14 December 2026

- New: a toolbar above the Body and Summary boxes, with buttons for bold,
  italic, headings, links, bulleted and numbered lists, quotes and code.
  Ctrl+B, Ctrl+I and Ctrl+K (⌘ on a Mac) work too. Every button can be
  undone with Ctrl+Z like ordinary typing, and pressing a list, quote or
  heading button again takes it off
- New: the Image button shows your pictures from Media; click one to put it
  in the text. A link takes you to Media to upload a new one
- New: a Preview tab shows the text as Wren will turn it into a page,
  without saving. It's shown in a sealed-off frame, so nothing in the text
  can run in the admin
- Without JavaScript, the boxes are the plain text boxes they always were


## 1.13.0 "Leucosticta" — 14 December 2026

- New: an article's date can now be changed in the editor. It's the date
  shown on the article and the one lists are ordered by; it can't be in the
  future (use "Publish on" to schedule). The editor also shows when the
  article was last updated
- New: Pin to top. A pinned article stays first in article lists, whatever
  its date; the RSS feed stays in date order
- New: Summary for lists. Shown in article lists instead of the automatic
  excerpt, and written in Markdown, so it can include a picture. It's also
  used in the RSS feed
- New: Site icon (Settings). Upload an SVG, PNG or ICO and Wren puts it on
  every page, replacing any icon your theme sets
- New: Logo (Settings). Themes show it with the new {{logo}} tag, or with
  {{brand}}, which is the logo if there is one and the site title if not.
  The built-in theme uses {{brand}}. The logo is also given to search
  engines as the publisher's logo
- New: SVG images can be uploaded to Media. Each one is checked first: files
  containing scripts, links to other files or XML entities are refused with
  a message saying why, and SVGs opened on their own can't run anything
- Fix: when a site had moved to a new domain, 1.12.1's notice on the Settings
  page stopped the Save settings button from working. The button to use the
  new address now sits at the top of the page, and Save settings works
- Database: adds two columns to posts automatically on first load


## 1.12.1 — 14 December 2026

- Fix: moving a site to a new domain (for example from a development
  subdomain to the real domain) no longer sends visitors back to the old
  address. 1.12.0 redirected every other address to the Site address, so a
  moved site bounced visitors to where it used to be, usually giving a 404.
  Wren now only redirects other forms of the site's own domain (www. or not,
  http or https); on a different domain the site is served normally
- When the site is being used on a different domain from its Site address,
  every admin page now says so, with a button to use the new address. The
  Site address is what search engines are given, so it's worth fixing
- Anyone who moved a site on 1.12.0: browsers remember permanent redirects,
  so visitors who were sent to the old address may need to clear their
  browser cache, or wait for it to expire, before the new address works for
  them


## 1.12.0 "Brunneicapillus" — 12 November 2026

- New: Site address (Settings). Wren uses it for every address search engines
  see: canonical links, og:url, sitemap.xml, robots.txt, RSS and IndexNow.
  Visitors arriving on another address, such as www. or http, are sent to it
  with a permanent (301) redirect, so Google sees one site instead of two.
  It's filled in the first time you use the admin after upgrading; check it
  in Settings. The admin is never redirected, so a wrong address can always
  be fixed, and Settings warns you if you're using the admin somewhere else.
  Leave it blank to keep the old behaviour
- New: Search title for pages and articles. When set, it's the title in
  Google and social shares on its own, instead of "Title · Site title". The
  editor counts the characters (50 to 60 works best)
- New: Home page search title (Settings). If you leave it blank, the
  homepage's title is now "Site title · Tagline" rather than just the site
  title
- Article lists (the home page or News) now have one main heading, and each
  article in the list is a second-level heading. Themes that style
  `h1.post-title` should change it to `.post-title` to keep list titles
  looking the same
- New: Share image for pages and articles. Without one, the first picture in
  the text is used, then the site's share image. Shared links now show a
  large picture card whenever there's an image, with its alt text
- New: Author name (Settings) with an optional author for each article. Articles
  show "By …" beside the date when one is set, and tell search engines their
  published and updated times and author, including the structured data
  Google uses for articles. Themes can use the new {{author}} tag
- New: Show in menu, on pages. Untick it for pages such as Thanks or Privacy:
  they work as normal but are left out of the menu
- The built-in theme's site name is no longer a heading, so each page has a
  single main heading
- Database: adds four columns to posts automatically on first load


## 1.11.0 "Hiemalis" — 4 November 2026

- New: support for licensed themes bought from a Wren Shop. A theme that is
  licensed says so with one comment in its theme.html; Wren then checks that
  this website holds a licence for it
- Settings → Theme licence: enter your licence key and press "Get licence",
  or paste a licence. Licences are signed by the shop and checked here, so
  they can't be forged or copied to another website
- A licensed theme with no valid licence for the site keeps working, but the
  footer says "Theme not licensed for this domain" and the admin shows a
  notice saying why
- Your own themes, free themes and starter packs are never checked. Test
  addresses (localhost, 127.0.0.1, .test, .local, .localhost) always pass,
  so sites can be built before they go live
- Licences last 30 days and Wren renews them by itself when fewer than 20
  days are left, from the admin or, at most every six hours, after a visitor's
  page has been sent (on most hosts). If the shop can't be reached, the site carries on; if
  the licence was cancelled or moved, the footer line appears
- Needs PHP's sodium extension (most hosts have it); Settings says if it's
  missing


## 1.10.0 "Arada" — 4 November 2026

- New: Wren tells you when a new version is out. The admin shows a notice
  with a link to download it from GitHub; updating is still a matter of
  replacing index.php
- Settings shows the version you have and when Wren last checked, with a
  "Check now" button and a switch to turn update checks off
- The check asks GitHub for the latest release at most twice a day, and only
  from the admin, so public pages are never slowed down. A slow or
  unreachable GitHub delays an admin page by three seconds at most, and a
  failed check is retried after an hour


## 1.9.0 "Obsoletus" — 2 November 2026

- New: "Hide from search engines" on any page or article. It adds a noindex
  tag, leaves the page out of sitemap.xml and skips the IndexNow ping. The
  page still works for anyone with the link
- Hidden pages and articles show a "hidden from search" tag in the admin
  lists. Articles hidden from search still appear in the RSS feed
- Database: adds a noindex column automatically on first load


## 1.8.0 "Mexicanus" — 28 October 2026

- Fix: articles are now dated when they are published, not when the draft
  was first saved. A draft started last week and published today shows,
  sorts and appears in RSS under today's date. Editing an already-published
  article keeps its date; pages and menu links are unaffected. Unpublishing
  and republishing an article moves its date to the republish
- New: scheduled publishing for articles. Set "Publish on" in the editor to
  a future date and time and the article publishes itself then, taking that
  time as its date. Scheduled articles stay hidden until due and show as
  "Scheduled · 4 Nov 09:00" in the admin list. A time now or in the past
  publishes straight away; clearing the field un-schedules
- No cron job needed: each visit makes one cheap indexed check for articles
  that are due, so an ordinary request writes nothing. Publishing is safe
  when two visits arrive together (each post goes out, and is pinged to
  IndexNow, exactly once)
- New setting: Timezone (default Europe/London), used to enter and show
  scheduled times; times are stored in UTC, so clock changes are handled
- Database: adds posts.publish_at, applied automatically on first visit


## 1.7.0 "Palustris" — 12 October 2026

- New: starter packs. A pack is one JSON file holding a theme, pages (with
  menu parents), menu links, starter articles and settings. Settings →
  Starter packs lists the packs in a `packs` folder beside index.php and
  accepts uploads; installing fills the pack's [[tokens]] from a short form
  of business details, with examples pre-filled so a demo is one click
- Installs run in a single transaction and never overwrite: clashing slugs
  get a suffix (and the pack's own cross-links follow them), and any
  existing theme.html is kept as theme-YYYYMMDD-HHMMSS.html.bak
- On a fresh install, if packs are present, setup hands over to the packs
  screen so a new site can start from a ready-made design
- New: Business details in Settings (after a pack install). Themes can show
  them with [[key]] tags, e.g. [[phone]], and [[phone_link]] gives a
  dialable tel: number, so header and footer details are edited in one place
- The packs folder is shielded from download: Wren adds its own .htaccess
  to it, and the supplied .htaccess refuses /packs/*.json as well
- New theme tag {{url:slug}} for linking to a page from a theme, e.g. a
  footer privacy link, that works with or without pretty URLs


## 1.6.1 — 10 August 2026

- Fix: 1.6.0's canonical redirect caused a redirect loop on hosts using the
  supplied .htaccess. Rewriting turns /article into index.php?q=article, so
  the redirect fired on ordinary clean-URL requests and bounced forever. The
  check now reads the browser's own query string rather than the rewritten
  one. Anyone on 1.6.0 with pretty URLs enabled should upgrade


## 1.6.0 "Hypoleucus" — 8 August 2026

- New: with pretty URLs switched on, old-style /?q=slug addresses now redirect
  permanently (301) to their clean equivalents, so every page has exactly one
  address. Search engines that indexed the old form during setup will
  consolidate onto the clean URLs; query strings such as ?pg=2 are preserved
- The admin area is deliberately exempt, so existing /?q=admin bookmarks keep
  working, and nothing redirects at all when pretty URLs are off


## 1.5.0 "Zeledoni" — 2 August 2026

- New: optional two-factor authentication for the admin. Standard TOTP
  (RFC 6238), so any authenticator app works — Google Authenticator, Authy,
  1Password and the rest. Verified against the RFC's official test vectors
- Setup requires a working code before 2FA is switched on, so you cannot lock
  yourself out; eight single-use recovery codes are issued (shown once,
  stored hashed) for a lost phone
- Used codes cannot be replayed, one step of clock drift is tolerated,
  failed attempts are throttled, and turning 2FA off requires your password


## 1.4.0 "Rufociliatus" — 2 August 2026

- New: menu links gain an "Open in a new tab" option (rendered with
  rel="noopener" for safety); existing links keep opening in the same tab


## 1.3.1 — 2 August 2026

- Fix: top-level menu items with submenus now align vertically with their
  siblings (the dropdown wrapper is inline-flex and centred, so it behaves
  in flexbox navs)


## 1.3.0 "Tanneri" — 1 August 2026

- New: heading-only menu items — leave a menu link's URL blank and it becomes
  a label that navigates nowhere but can hold a dropdown (e.g. a "Company"
  heading with About, Privacy and Contact beneath it)
- Menu parents can now be top-level links as well as pages; labels stay
  keyboard-focusable so dropdowns open by keyboard too
- A label's own address harmlessly redirects to the homepage


## 1.2.0 "Sissonii" — 1 August 2026

- New: layered menus — pages and links can nest one level under a top-level
  page via a "Menu parent" selector; parents render as hover/focus dropdowns
  with sensible default styling injected automatically (override with your
  own .menu-sub / .menu-drop rules if you like)
- Visiting a child marks the parent branch active; deleting or demoting a
  parent promotes its children back to the top level, and unpublished parents
  never hide their children
- New: "Articles menu position" setting — when using a static homepage, the
  articles entry (Blog/News) now orders among your pages instead of always
  sitting first


## 1.1.0 "Ochraceus" — 1 August 2026

- New: per-post comment control — every article and page editor gains an
  "Allow comments" checkbox (alongside the site-wide Settings toggle)
- Pages can now opt in to comments (for a guestbook or feedback page);
  new pages default to comments off, new articles to on
- Upgrading: existing articles keep comments on; existing pages stay
  comment-free — nothing changes until you tick the box


## 1.0.0 "Troglodytes troglodytes" — 1 August 2026

Wren is stable. The upgrade procedure — replace index.php, the database
updates itself — is now a promise.

- New: comments on articles, with moderation-first design — every comment
  waits in the admin's new Comments tab (with a pending count badge) until
  approved; nothing appears on the site without the author's say-so
- Comment spam defences: honeypot field, per-visitor rate limiting, CSRF
  protection, and full output escaping; deleting a post removes its comments
- New: settings toggle to disable comments site-wide
- Approving a comment pings IndexNow so search engines see the updated page

(1.0.0 also includes the media library introduced as 0.7.0 in the same
release cycle: validated image uploads, thumbnail grid, click-to-copy
markdown, and a PHP-execution guard on the media folder.)


## 0.7.0 "Musculus" — 1 August 2026

- New: media library — a Media tab in the admin for uploading images (JPG,
  PNG, GIF, WebP), with a thumbnail grid, click-to-copy markdown snippets,
  and delete
- Uploads are strictly validated: extension whitelist, MIME sniffing, and a
  real image-decode check; filenames are sanitised, collisions auto-suffixed,
  and a guard file blocks anything in /media from ever executing as PHP
- Images are plain files in a /media folder beside index.php — served
  statically, backed up by copying the folder


## 0.6.0 "Bewickii" — 30 July 2026

- New: IndexNow built in — publishing, updating, or deleting an article or
  page quietly pings api.indexnow.org so Bing, DuckDuckGo, Yandex, Seznam
  and Naver recrawl within minutes (Google reads the sitemap instead).
  Zero configuration: the key generates itself and is served automatically;
  a settings toggle turns it off. Fire-and-forget with a 2-second timeout,
  so publishing never blocks or breaks on hosts without outbound requests
- Fix: settings written and re-read within one request no longer return a
  stale value


## 0.5.0 "Ludovicianus" — 30 July 2026

- New: menu links — a third content type alongside articles and pages, managed
  from a Links tab in the admin. A link has a label, a URL, a menu position,
  and a published toggle; bare domains are normalised to https automatically
- New: each link's slug doubles as a short URL on your own site
  (e.g. /download can redirect to your latest GitHub release)
- Sitemap correctly lists only articles and pages


## 0.4.1 — 30 July 2026

- Fix: article excerpts and automatic search descriptions no longer include
  the contents of style or script blocks embedded in a post's HTML


## 0.4.0 "Pacificus" — 30 July 2026

- New: SEO throughout — every article and page gets a "Search description"
  field (automatic excerpt when blank), plus canonical URLs, Open Graph and
  Twitter card tags on every public page
- New: sitemap.xml, generated live from your published content
- New: robots.txt route pointing crawlers at the sitemap (pretty-URL sites)
- New settings: site search description and an optional social share image
- Themes need no changes: tags are injected into any theme automatically,
  or place {{seo_head}} in yours to control the position


## 0.3.0 "Hiemalis" — 30 July 2026

- New: pages have a "Show title on the page" option — untick it to render the
  page body without the big heading, made for static homepages
- New: automatic database migrations — upgrading is still just "replace
  index.php"; the database updates itself on the next page load
- The browser tab title and menu label still use the page's title either way


## 0.2.0 "Aedon" — 30 July 2026

- New: static homepage — Settings → "Homepage shows" can point the front page
  at any published page instead of the article list
- New: articles page — when a static homepage is set, the article list moves to
  its own menu entry with a configurable name and slug (default "Blog"),
  with pagination intact
- The chosen homepage is dropped from the page menu (it is "Home") and its old
  address redirects to / so each page keeps one canonical URL


## 0.1.0 "Troglodytes" — 30 July 2026

First release.

- Single-file engine (index.php), SQLite database created on first run
- One-minute browser setup: site title, admin account, seeded first article
- Articles (home page + RSS) and pages (site menu, orderable), markdown editing
- Drafts, pagination, slugs with collision handling, 404 page
- Theming via a single optional theme.html with {{tag}} placeholders
- Security: password_hash, CSRF tokens on every form, prepared statements,
  login throttling, escaped output, optional .htaccess that also shields wren.db
