# Source inventory

Source: https://www.firstnationsbroadcasting.org/ (observed 4 November 2026). Primary language: English. External anchor links from the source content were excluded from the initial build per user instruction (social media links were later added to the footer). Source-owned images are localized; relevant video content remains in player embeds.

| Source URL | Local alias | Family | Coverage |
| --- | --- | --- | --- |
| `/` | `/first-nations-broadcasting` | Landing page | Overview, campaigns, showreel, NAIDOC and Croctober videos, online TV promo, broadcaster profile, studio, mobile radio app promotions, latest production videos, selected local imagery, latest news and services. Social/contact destinations remain omitted. |
| `/production` | `/production` | Service page | Sea Eagle Productions, equipment, production work, translation capability. |
| `/radio` | `/radio` | Station directory | Full descriptions for all five live radio stations, source station logos, and the configured radio player. |
| `/television` | `/television` | Channel directory | Full descriptions for all four live channels, source logos, cultural advisory, online TV promo embed and configured TV player. |
| `/about` | `/about` | About page | Ownership, broadcasting scope, content focus and contact route. |
| `/sponsorship` | `/sponsorship` | Advertising page | Advertising and sponsorship contact details. |
| `/contact` | `/contact` | Contact page | Source email, phone number and Darwin street address. |
| Added later | `/showreel` | Video page | Full-window showreel player. |
| Added later | `/watch-live` | Live player | First Nations TV and Tourism TV channels with programme guide. |

Eight YouTube video players are embedded using privacy-enhanced player URLs. Radio and TV pages render the HLS player templates after their station/channel content. The templates load the `hls.js` and `@larrakia/player` scripts in order; stream URLs, player IDs, colors and TV widths come from the live pages and are stored in config, editable at `/admin/config/media/fnb-streams`. All five radio manifests responded HTTP 200 and allow CORS. First Nations TV and Tourism TV playlists responded HTTP 200; the TV server only returns an allow-origin header for the original source domain, so a different Drupal domain needs to be added to its CORS policy. Darwin TV and Business TV currently return HTTP 404 `Feed not present` from the source server. The homepage collection now includes the source’s online-safety podcast labels, five radio station marks, four TV station marks, contact prompt and supporter heading. The original two podcast players and short station audio samples are not available as portable local media, so podcast labels are retained without playable audio. The source nav’s “Digital Media” destination is external and is not recreated. About, Sponsorship and Contact are internal source pages discovered through linked content and included in local navigation. Source-owned brand marks, station logos, profile images, campaign artwork, app promotions and community photos are bundled under `web/themes/custom/fnb/assets/source/`. The social carousel uses localized images; no external social feed or anchor destination is embedded. The footer includes source contact details and a Drupal Login link. No forms or trackers are reproduced.

The first build missed the source’s section background images. The 13 public background assets found in the source HTML were localized, optimized as WebP, and assigned to their matching homepage, Production, About, Sponsorship and Contact sections. Their file-to-section mapping and source provenance are documented in `../web/themes/custom/fnb/assets/source/README.md`.

Responsive behavior: shared sticky dark header collapses to an accessible touch menu; content grids collapse to one column on narrow screens. Source video players, channel and station marks, mobile promotions, and source imagery are represented locally. The source social feed and outbound destinations are intentionally omitted. Alias `/` is intended to route to the local Broadcasting landing page.
