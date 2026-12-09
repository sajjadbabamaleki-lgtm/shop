# Article inbox

One JSON file per article: `slug`, `title`, `excerpt`, `body` (paragraphs
separated by a blank line; a line on its own is a heading), `tags`,
`shop_links` (`[{label, path}]`, paths on this shop), `published_at` (ISO, in
the future; omit for a draft).

Pushing a file here — on any branch — makes `.github/workflows/post-articles.yml`
POST it to `https://vikyplus.ir/api/articles/inbox` with the
`ARTICLE_INBOX_TOKEN` secret. No deploy, no Liara credit. An article whose slug
already exists is left alone (409), so a file can stay here for ever.
