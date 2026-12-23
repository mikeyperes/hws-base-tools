# Knowledge Base and FAQ output

Use Settings → Website Base Tool → Custom Post Types. The two editor switches
control registration. Public content requires a separate selection. Existing
article URLs use the saved archive slug. With category links enabled, the
lowest term ID supplies the extra segment. The native flat route remains
available. The index links every assigned category to its articles.

The theme supplies all styles. The following examples show the selectors for
[the archive](../src/Knowledge/KnowledgeIndex.php), [the trail](../src/Knowledge/KnowledgeArticle.php)
and [FAQ lists](../src/Knowledge/FaqList.php).

```html
<main class="hws-knowledge-index"><h1>Knowledge Base</h1>
<section id="knowledge-7"><h2>Setup</h2><ul><li><a href="/knowledge-base/setup/start/">Start</a></li></ul></section></main>
<nav class="smpi-breadcrumb-nav" aria-label="breadcrumbs"><p><a href="/">Home</a> - <a href="/knowledge-base/">Knowledge Base</a> - <a href="/knowledge-base/#knowledge-7">Setup</a> - <span class="smpi-breadcrumb-current">Start</span></p></nav>
<div class="hws-faq-directory"><article class="hpc-faq-item"><h3 class="hpc-faq-question">Where do I start?</h3><div class="hpc-faq-answer">Open Setup.</div></article></div>
```

Use `[hws_knowledge_index]` on a separate page or enable the archive index.
Use `[hws_faq_list category="setup"]` for one category or omit category to
show all questions. Missing categories render nothing. Questions sort by
Core display order, title and post ID. FAQPage includes only rendered answers.
No shortcode changes the assigned page or the existing inline FAQ shortcode.

Optional example CSS for the site's own stylesheet

```css
.hws-knowledge-index section { margin-block: 2rem; }
.smpi-breadcrumb-current { font-weight: bold; }
.hws-faq-directory .hpc-faq-question { margin-block-end: .5rem; }
.hws-faq-directory .hpc-faq-answer { margin-block-end: 1rem; }
```

The sitemap rows are post_type_knowledge-base and post_type_faq.
They recommend inclusion only for public types. Local consumers may use the
[Core reader](../lib/hexa-wordpress-plugin-core/docs/knowledge-sources.md).
An empty page or post selection shares no ordinary pages or posts.
