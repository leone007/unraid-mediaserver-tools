# Arctic Fuse 2 JELLYNAS (skin.arctic.fuse.2.jellynas)

A fork of [Arctic Fuse 2](https://github.com/jurialmunkey/skin.arctic.fuse.2) by jurialmunkey for Kodi 21 Omega,
licensed like the original under CC BY-NC-SA 4.0 (non-commercial, attribution, same licence). Only the changes are
kept here, as patches against the pinned upstream commit (`tools/kodi_skin_build.py`: branch `omega`, 2.12.12).

Build: `python3 tools/kodi_skin_build.py` -> `../outputs/skin.arctic.fuse.2.jellynas-<version>.zip` (about 67 MB; not
in git, every version would stay in the history). `--publish` uploads it to the GitHub release `skin.arctic.fuse.2.jellynas`
and writes `dist/kodi/skins/addons.xml`: repository.jellynas 1.0.1+ reads it as a second `<dir>` with the release
download path as datadir, so Kodi updates the skin like the add-on. First install without the repository: Install from zip file.

Patches:
- `01-centred-text-menu.patch`: with Skin settings > Layout > Customise style > Home > Categories = Text, the
  categories are a Jellyfin-like centred bar (dark rounded background, white pill on the focused item, dim pill on
  the current one), every category at a fixed place (upstream shows the items relative to the focused one, so the
  first ones slide out to the left).
- `02-card-second-line.patch`: with Skin settings > Layout > Customise style > Viewtypes > Text labels = Detailed,
  the second line under a card shows the item property `sublabel` first (plugin.video.jellynas: `KEDD 02:00 ·
  S01E05`, `S1:E4 · title`); upstream picks the series name or the premiere date before Label2. Patched in the
  template `shortcuts/skinvariables-labels.xml` and in the shipped generated includes.
- `03-imdb-badge.patch`: a badge in the top left corner of landscape and poster cards: green with the add-on's
  `jellynas.badge` text (This week: Available), else (not on `jellynas.kind=week` items) yellow IMDb: the add-on's
  property `jellynas.imdb`, else Kodi's IMDb rating of the item (`ListItem.Rating(imdb)`); rounded corners from
  `files/media/jellynas/badge_r4.png` (4 px) and `badge_r1.png` (1 px, the black score box) (our own files under `files/` are copied over the skin; Kodi reads loose
  textures from `media/` next to Textures.xbt).
- `04-home-poster-grid.patch`: Home with the vertical side menu: when the focused menu item's path is the add-on's
  All movies or All series folder (`plugin://plugin.video.jellynas/?mode=allmovies|allseries`, expression
  `Exp_JellynasGrid`), a vertical poster panel (id 4900, AF2 `List_Poster_Row` cards with the badge) fills the area
  right of the menu instead of the widget rows and their info panel; Right from the menu goes into it, Left or Back goes back to the menu.
  Up from the first row opens the grid bar: a letter row (A-Z, #; id 4910; the active letter again = off) and buttons (4920: Sort, Watched,
  Genre, Clear filters). The choices are Home window properties `JellynasGrid.<movies|series>.*` added to the grid's
  path (`$VAR[JellynasGrid_Query]`); the add-on (0.1.8) does the filtering, Sort and Genre are its dialogs
  (`?mode=pick`). Active filters show in a small line above the grid. Labels come from the add-on (`$ADDON[...]`). A plain background covers the spotlight fanart behind the grid. The XML is written by `gen_grid.py`.
- `05-livetv-guide.patch` (written by `gen_tv.py`): the side menu item Live TV (path with `TVGuide`, `TVChannels` or
  `pvr://`, expression `Exp_JellynasTV`) opens Kodi's TV guide window a second after it gets focus (alarm
  `jellynastv` from `Home_Menu_List_HiddenButton`, cancelled when the focus moves on) or at once with Right; back from
  the guide the item does not reopen it (`JellynasTV.Opened`, set by the guide window) until another item had focus; the
  alarm is armed again on every refocus. Plain background, no widgets.
  Since 2.12.12.37 every other side menu item enters its content a second after it gets focus, exactly as Right
  would (alarm `jellynasgo` = `Action(Right,10000)`, same hidden button); Right on the list stores the item in
  `JellynasGo.Item` (Home), so Left/Back from its content does not enter it again; another item clears it; up, down,
  left, right, Back, Info, the search button and leaving Home cancel the alarm. Also on Kodi start.
- `06-tv-guide-look.patch` (written by `gen_guide.py`): Jellyfin-like TV guide: dark blocks with 4 px corners and 3 px gaps
  (`Layout_JellynasGuide_Programs`, no genre colours, no pills that shrink to circles), the airing programme lighter, the
  focused one white, title plus start-end time, a red dot for recording or timer; channel column number, logo, name
  (`Layout_JellynasGuide_Channels`); plain background; Left at the start of the grid = Back to Home (with the Kodi
  setting PVR > Guide > Past days to display = 0 the grid starts now).
- `07-home-catalog.patch` (written by `gen_catalog.py`): the side menu item whose path is the add-on's Catalog folder
  (`?mode=catalog`, `Exp_JellynasCatalog`) shows tabs Movies | Series | Requests (list 4950, Left/Right switches at
  once, Down into the rows) and per tab a grouplist (4960/4970/4980) of three poster rows from the add-on: trending
  (split by type), popular, upcoming; requests: processing, coming soon, available. Plain background.
- `08-poster-row-labels.patch` (a `git diff` on top of 07): poster cards that carry our `sublabel` show the title and
  the second line under the poster (not in the rows above the focused one, their text would show behind the info panel), as on the Catalog page (`Layout_Poster`; Catalog cards draw their own); in
  `List_Poster_Row` (widget rows, the poster grid, the cast row) the poster is 210x300 in a 250x400 item, and the Home
  widget row pitch is 50 higher (`widget_label_t` -530 and the top bumper `widget_tbump_h` 50 lower, every row style; the list and grouplist heights stay equal, otherwise a focused row lands elsewhere going up than going down); the IMDb badge 14 px from the top and left
  edge, the green text badge 14 px from the bottom and left edge, both on the same card (This week shows both);
  Catalog details (`jellynas.kind=catalog`): no Trailer and Wiki buttons, Play only with `jellynas.playable`.
- `09-hu-season-labels.patch` (2.12.12.28): the Hungarian episode badges say évad, not szezon: Sorozatnyitó, Évadnyitó, Évadközi nyitó, Sorozatzáró, Évadzáró, Évadközi záró (upstream hu_hu strings 31210-31218 said Szezon bemutató, Szezon finálé, Rész bemutató).
- `10-process-info.patch` (2.12.12.29): Player process info (O key) is one window for films and live TV: the PVR tuner rows (signal, SNR, BER, mux...) are gone (pvr.kofin has none); new rows Audio | Subtitle, Display (screen mode + render fps), Playback | Cache (Direct Play / Transcode guessed from the played URL, cache level), Ends at | Chapter (films) or Channel | Programme ends (live TV). Strings 31900-31913 (en_gb, hu_hu). 2.12.12.30: render fps on its own line; a chapter name that is only Chapter N / Fejezet N is not shown. 2.12.12.31: the render fps is labelled GUI (it is Kodi's GUI rate, not the video's).
- `11-jelly-branding.patch` (2.12.12.32): JELLY branding. The loading splash (`Hub_Widget_Splash`, startup window 1198 and the wait-for-widgets splash) shows `media/jellynas/jelly_loading.jpg` over the whole window (scale: 3:2 crops the sides) with a spinner and "Betöltés…" (string 31920) in the dark band, 110 px above the bottom, centred on the window. Vertical side menu: the top picture is the Jellyfin user's (`Image_JellynasUser`: Home property `JellynasUser.Image` from plugin.video.jellynas 0.2.9, else the Kodi profile picture), a 66 px rounded square in a 76 px cyan-to-pink frame (`avatar_mask.png`, `avatar_frame.png`); the options (hamburger) button is gone (search Up wraps to the last menu item, the last item Down to search); the Kodi logo at the bottom is the round JELLY badge (`jelly_badge.png`, 72 px, the logo's box). Textures: `gen_jelly_media.py` from `forras/`. 2.12.12.33 (owner on the Shield 4K TV: picture and badge looked soft): every texture is 4x its skin size (badge 512 px = the source, frame 304, mask 264, spinner 144; shapes supersampled and reduced with LANCZOS), the badge has its own 72 px box and is no longer under AF2's 70 % fade (the label keeps it); add-on 0.2.10 asks the user picture at maxWidth/maxHeight 512, quality 95. 2.12.12.34 (Fire TV Stick 4K Max: the 4x badge looked jagged): textures 2x their drawn size, pre-filtered (badge 144 LANCZOS + light unsharp mask, frame 152, mask 132, spinner 72), add-on 0.2.11 asks the picture at 132 px. 2.12.12.35: no unsharp mask on the badge (it gave light halos), plain LANCZOS. 2.12.12.36 (owner: the frame was smaller than the search circle): avatar frame line 80 px outside (box 88, picture 78), badge 80 px = the search button's focus circle (`circlebutton.png` 160 px with an 80 px disc), all on the same centre x (100 px from the menu's right edge); textures 2x (frame 176, mask 156, badge 160). Vertical positions unchanged. 2.12.12.38 (owner: the Jellyfin pictures are round now, with their own neon ring): the user picture is cut round at 84 px (mask 168) and the square frame is gone (`avatar_frame.png` is no longer used); the ring's outer edge is about 80 px.

The menus and widgets are shared with Arctic Fuse 2 (script.skinvariables keeps them under the upstream skin id);
the skin settings (`addon_data/<skin id>/settings.xml`) are per skin id and are copied once by hand.
