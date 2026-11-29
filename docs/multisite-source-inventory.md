# Multi-site source inventory

This is the initial migration map for the additional site definitions. Content is intended to be represented with the existing Drupal page, parent content block, photo/text, YouTube, live-player and footer components.

## First Nations Radio

Source: [firstnationsradio.org](https://www.firstnationsradio.org/)

The home page has a centered brand/logo area, app promotion, Play Live radio player, advisory text, First Nations TV and Tourism TV watch-live cards, and a programme guide. The existing header template can be reused with the logo centered through a site-specific header variant; the current live-player and watch-live components can be reused without placing embedded player HTML in rich text.

The `/first-nations-radio` source page provides the main editorial content to migrate into page-layout blocks: Spotify/news promotion, online-safety podcast links, broadcaster profile, radio/television promotion, contact information, service cards, sponsorship section and support logos. Contact details should be moved into the shared footer block for this site. The source About, Contact and Sponsorship pages map naturally to the existing page type and photo/text components.

## Darwin FM

Source: [darwinfm.org](https://www.darwinfm.org/)

The home page is primarily image-led: centered XStream/Darwin FM branding, a Listen Live action, dance/party hero content, event imagery, mobile-app promotion, upcoming events, contact information and supported-by logos. This is a good first migration candidate because most sections map to photo/text or gallery components with limited prose.

The source Contact page supplies the footer contact material: Unit 38–40, 21 Cavenagh Street, Darwin NT 0801, office hours Monday–Friday 9am–5pm, phone `(08) 8943-7900`, and `info@fnb.media`. External source links and social destinations remain excluded unless explicitly supplied for the site definition.

## Site-specific fields required

Each site definition needs its own hostname, local path, public URL, S3 prefix, logo, header menu, footer contact details, shared header block and shared footer block. Content blocks should remain shared in code but stored per site, so revisions and media cannot leak between sites.

## Current local shell

The implementation exposes `/fnb`, `/fnr`, and `/darwinfm` from the shared Drupal application. `/` displays a chooser, and each additional site has its own editable home page, header and footer. The installed FNR logo is retained in the FNR header. FNB's component bundle definitions, layout choices, renderer and Twig templates are shared by all three sites; imported component entities are assigned a `field_site_id` so the site's content and chrome stay separate. The FNR and Darwin FM home pages and scoped blocks were reset to clean starter shells for the next content import.
