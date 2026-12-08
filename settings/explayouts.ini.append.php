<?php /* #?ini charset="utf-8"?

# The layout spec service of explayouts_core (expLayoutsCoreSpecService; exp:layouts:*, the tron program, expai).
# It changes layout drafts only and never publishes. doc/SPEC_SERVICE.md describes every setting.
[SpecSettings]
# The layout groups (LayoutType_* Group=) specs may change. admin layouts draw the administration interface and are
# left out by default.
AllowedGroups[]
AllowedGroups[]=site
AllowedGroups[]=mail
# Parameters that hold raw HTML (<block>/<parameter>). A spec may not set them unless AllowRawHtml=enabled; a value
# the layout holds already passes as it is.
RawHtmlParameters[]
RawHtmlParameters[]=html/content
AllowRawHtml=disabled
# Parameters that hold rich text (<block>/<parameter>): cleaned through an allowlist of elements and attributes.
RichTextParameters[]
RichTextParameters[]=rich_text/content
# Parameters that hold a link (also every parameter whose name ends in _url or :url): http, https, mailto, tel and
# paths only.
UrlParameterNames[]
UrlParameterNames[]=link
UrlParameterNames[]=url
UrlParameterNames[]=href
UrlParameterNames[]=image_url
UrlParameterNames[]=link_url
UrlParameterNames[]=video_url
UrlParameterNames[]=embed_url
UrlParameterNames[]=src
# Limits of one change.
MaxSpecBytes=1048576
MaxBlocksPerApply=200
MaxDepth=4
MaxParameterBytes=65536
MaxCollectionItems=100
# History entries kept per layout (the oldest go first).
HistoryLimit=200

*/ ?>
