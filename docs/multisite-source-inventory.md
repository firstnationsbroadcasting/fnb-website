# Multi-site source inventory

This is the initial migration map for the additional site definitions. Content is intended to be represented with the existing Drupal page, parent content block, photo/text, YouTube, live-player and footer components.

## First Nations Radio

Source: [firstnationsradio.org](https://www.firstnationsradio.org/)

The home page has an app promotion, live radio player, First Nations TV and Tourism TV cards, a cultural advisory, and a programme guide. The import uses the existing shared radio-player component for the configured stream and the existing TV/EPG component for the channels and schedule feed. The installed FNR logo remains in its header.

The `/first-nations-radio` source page is represented at `/fnr/first-nations-radio` with the existing editable page, live-player, YouTube, photo-and-text and service-grid components. It includes the Listen Live player, app links, Spotify/news promotion, broadcaster profile with image beside text, safety video, service descriptions, and a link to the dynamically generated TV guide rather than static schedule images. The FNR header's First Nations Radio link points directly to this page. Contact details are added to the shared footer when its fields are empty. The source About, Contact and Sponsorship pages map to existing page and text components. The member route is a protected login form and is not recreated as a local form.

## Darwin FM

Source: [darwinfm.org](https://www.darwinfm.org/)

The home page uses the shared page and component definitions: XStream branding, Listen Live action, dance/party hero copy, event imagery, mobile-app promotion, events, video previews and the Supply Nation partner mark. The imported `/darwinfm` home page remains a scoped, editable `fnb_page`; it does not define DarwinFM-only component bundles or layouts. The source lists events dated July and August 2026, so the import labels them as events featured by DarwinFM rather than upcoming events.

The `/darwinfm/sponsorship` and `/darwinfm/contact` pages use existing `site_component` layouts and are linked in the DarwinFM header menu. The source Contact page supplies footer contact material: Unit 38–40, 21 Cavenagh Street, Darwin NT 0801, office hours Monday–Friday 9am–5pm, phone `(08) 8943-7900`, and `info@fnb.media`. Sponsorship enquiries go to Mike at Media and Sponsorship Sales, 0412 295 707, mike@mediaandsponsorshipsales.com.au. The local XStream logo is also used in the DarwinFM header when no logo is already set.

The homepage exposes three original HLS video streams with local preview thumbnails where available. The stream media itself remains hosted by DarwinFM because the source provides segmented HLS playlists rather than downloadable video files.

## Site-specific fields required

Each site definition needs its own hostname, local path, public URL, S3 prefix, logo, header menu, footer contact details, shared header block and shared footer block. Content blocks should remain shared in code but stored per site, so revisions and media cannot leak between sites.

## Current local shell

The implementation exposes `/fnb`, `/fnr`, and `/darwinfm` from the shared Drupal application. `/` displays a chooser, and each additional site has its own editable home page, header and footer. The installed FNR logo is retained in the FNR header. FNB's component bundle definitions, layout choices, renderer and Twig templates are shared by all three sites; imported component entities are assigned a `field_site_id` so the site's content and chrome stay separate. DarwinFM's empty shell is populated by `fnb_site_update_11041`; First Nations Radio public pages are imported by `fnb_site_update_11042`. `fnb_site_update_11043` replaces the imported static schedule image grid with a dynamic guide reference, and `fnb_site_update_11044` adds the shared Watch Live television/EPG component at the end of the FNR First Nations Radio page. These updates preserve populated page content apart from those targeted changes. The FNR import keeps its installed logo and only populates the homepage when it is empty, using the shared configured radio player and TV/EPG component.
