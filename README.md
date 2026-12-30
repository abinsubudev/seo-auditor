# SEO Auditor

Type a web address and it reads the pages, tests every link and shows what to fix first. PHP and plain JavaScript. The only package is Lighthouse, and it is optional.

Try it: https://abinsubudev.github.io/seo-auditor/ (the free server sleeps when nobody uses it, so the first audit can take a minute to start)

I built it after working on a finished website that had no pages in Google at all. Every page had a canonical tag that still pointed to an old address, so Google was being told the real site was somewhere else. Nothing on the screen looked wrong. This tool puts that kind of problem at the top.

## The report

- **Overview**: the score, what to fix first and how many points each fix is worth, how many pages Google can show, and what changed since the last audit
- **Issues**: every problem with the reason, the fix, code to copy and the exact places. When the same mistake repeats on every page, it says so once, because it is in the header or the theme. Mark problems as done while you work
- **Pages**: a table you can sort and filter. Open a page to see how it looks in the search results
- **Checks**: all 57 checks, passed and failed
- **Speed**: Lighthouse with a screenshot, a filmstrip of the page loading, and what to improve, then the slowest and largest pages

Export it as a spreadsheet, as JSON or as a printed copy for a client. Finished reports are kept in your own browser. There is a dark mode, and it works on a phone.

The iceberg on the overview is a map of the site. Titles, headings and images are above the water, because visitors see them. Canonicals, indexing, links, speed and accessibility are below, where search engines look. Healthy ice stays clean. As problems add up it turns blue, then grey, and cracks. Click a part to see its problems.

The ice, the sky and the water are not photos. They are drawn by shaders in `art/`, and `art/render.py` turns them into pictures.

## What it checks

- **Titles and descriptions**: missing, repeated, cut off in Google, or saying nothing ("Home")
- **Headings**: no h1, empty headings, skipped levels
- **Images**: missing alt text, broken files, no width and height
- **Links**: broken links inside and outside the site, redirects, links to localhost, social icons with no profile
- **Canonicals**: wrong domain, broken page, more than one, all pointing to the home page
- **Indexing**: robots.txt, noindex, sitemap errors, a sitemap that belongs to another site, broken structured data
- **Speed and security**: slow server, no compression, heavy images, blocking scripts, http
- **Accessibility**: no viewport, zoom turned off, fields, links and buttons without names
- **Lighthouse**: Google's own test for any page, as a phone or a computer

Every problem says why it matters, how to fix it, and exactly where it is.

## Run it

You need PHP 8.1 or newer with curl, dom and mbstring. XAMPP has all of them.

```
php -S localhost:8000 -t public
```

Then open http://localhost:8000. With XAMPP, put the folder in `htdocs` and open `http://localhost/seo-auditor/public/`.

From the command line, which ends with 1 when there are errors, so it can stop a deployment:

```
php bin/audit.php example.com --pages=20
```

On Windows, double-click `start.bat`. It finds PHP or XAMPP, sets up Lighthouse the first time if you have Node.js, and opens the page.

Settings are in `config.php`.

### On a public server

The `Dockerfile` and `render.yaml` put it on [Render](https://render.com), whose free plan is enough. There, each visitor gets 10 audits an hour (`AUDITS_PER_HOUR`), so nobody can use it to flood other websites.

### Lighthouse

Everything else works straight away. Lighthouse needs one of these:

- **On your computer, without an account**: run `npm install` in this folder. You need Chrome and Node.js 22.19 or newer. This way can also test local sites.
- **Through Google**: paste a free [PageSpeed Insights key](https://developers.google.com/speed/docs/insights/v5/get-started) on the Speed screen, or set it as `PAGESPEED_KEY` on a server.

## How the score works

Each part starts at 100. An error takes away up to 60, a warning up to 25 and a tip up to 6, depending on how many pages have it. The parts are then averaged, with titles, canonicals and indexing counting the most. If something keeps the whole site out of Google, the score can't go above 35, however good the rest is.

## Opening addresses safely

A tool that opens any address people type can be used to reach private machines. `src/Guard.php` looks up every host first, refuses private addresses, and ties the request to the address it checked. Every redirect goes through the same check. Set `allow_local` to `true` in `config.php` only on your own computer, to test a site before it goes live.

The crawler follows robots.txt, opens five addresses at a time and reads 50 pages at most.

## Tests

```
php tests/run.php
```

They start two small websites. One is clean and must come back with no problems and 100 points. The other has 29 known mistakes, and the report must list exactly those.

## Good to know

- It reads the HTML the server sends. Pages that are built in the browser by JavaScript will look empty.
- Some sites turn robots away. Their links are left out instead of being called broken.
- The score is mine, not Google's. The Lighthouse numbers are Google's.

Fonts are Figtree and JetBrains Mono, under the SIL Open Font License (`public/fonts/OFL.txt`).
