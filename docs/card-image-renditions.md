# Card image renditions

HWS Base Tools registers `hws-card-small` (400px) and `hws-card` (570px).
WordPress generates those two uncropped WebP copies through its image editor
when generating attachment metadata. The sizes preserve proportions and never
enlarge the original. Other attachment sizes keep their existing formats.

Elementor Loop Grid, Loop Carousel, Posts and Archive Posts get card-sized
images with a static `src`, a width-descriptor `srcset`, and breakpoint-aware
`sizes` in their HTML. The widget's columns, gaps and enclosing boxed width
supply the default geometry. The existing `rr-category-grid` class uses its
publication shell's responsive padding and actual column widths. Custom CSS
can supply a different value through `hws_base_tools_card_image_sizes`.
The existing compact `rr-profile-grid` uses a static file up to 72px wide for
its 45.5px image slot. URLs, alt text, crop, dimensions and loading attributes
of the surrounding card keep their existing behavior.

Existing attachments can be backfilled in batches by passing each attachment's
existing metadata and ID to
`HWS\BaseTools\FrontendContent\CardImageFiles::generate()` and saving changed
metadata with `wp_update_attachment_metadata()`. The generator reuses
complete files and only updates the two card entries. It preserves originals
and every other attachment size. A source narrower than the small rendition
produces a single WebP at its own width.

External and unbackfilled photos use a source-keyed cache under
`uploads/hws-loop-images/`. The first render that needs a copy creates it
using WordPress's safe HTTP and image editor APIs. Concurrent first renders
share the same cached download. The browser receives only static WebP
addresses and needs no sizing script or WordPress lookup.

Post Info author avatars keep their existing static delivery at twice the
configured pixel box. A 22px box uses a 44px rendition and a 28px box uses a
56px rendition. Gravatar requests and cached local uploads use those same
existing rules.

## Responsive heroes

Add the existing `hws-fi-hero` class to an Elementor image or featured-image
widget, regardless of site type or selected WordPress image size. This explicitly
opts that hero into measured delivery; untagged images and byline avatars retain their own delivery. There is no new setting, page CSS or page script.

The shared delivery observer reads the actual image box on first visibility and
on layout/viewport changes. It sets `sizes` to that exact CSS width in pixels,
then offers proportional WebP candidates for 1x and 2x. The 1x candidate rounds up to eight pixels so native selection
does not jump to the 2x file; the 2x candidate rounds down. Hero candidates are capped at 2560px and the source width. A 342px box offers 344w/680w; a 944px box offers 944w/1888w
when the source is large enough. A 1200px source limits the latter to 1200w.
A 635.3359375px desktop box declares `sizes="635.3359375px"`, not 800px.
The selected builder size and attachment remain intact; only browser delivery
uses the measured renditions.

Hero endpoint signatures bind the 2560px maximum. Legacy card endpoints are no longer accepted. Avatar delivery, safe-source validation and no-upscale behavior remain compatible.
Local source dimensions are read directly; external dimensions are resolved
through the existing safe fetch/cache. No attachment metadata or content is changed.

Hero loading still requires JavaScript and a signed request to WordPress. Until the observer runs the hero uses the existing lightweight placeholder.
Links, alt text, orientation fallback, crop, dimensions and loading attributes
remain in place. The feature has no dependency on publication templates.
