<!--
  JELLYNAS Kodi útmutató – EZT A FÁJLT SZABADON SZERKESZTHETED.
  Szerkesztés: github.com/leone007/unraid-mediaserver-tools → kodi/site/utmutato.md → ceruza ikon → Commit changes.
  Mentés után 1-2 perc, és kint van a kodi.leone007.net-en (GitHub Actions építi).

  Szabályok:
  - Az első sor (# ...) az oldal címe, az utána jövő bekezdés a bevezető.
  - Minden "## " kezdetű sor egy lenyitható lépés lesz. A cím elején a "0 ·", "1 ·" a sorszám.
  - `kódba tett` cím (pl. `https://kodi.leone007.net/kodi/`) mellé az oldal Másolás gombot tesz.
  - Kép: tedd a kodi/site/kepek mappába, és írd ide: ![leírás](kepek/fajlnev.png)
  - "> " kezdetű sor = kiemelt megjegyzés (sárga csík).
  - Kulcsot, jelszót, belső IP-címet ne írj ide: az oldal nyilvános.
-->

# Kodi a JELLYNAS-hoz

Tévére, projektorra és androidos boxra (Google TV, Android TV, Fire TV). Kb. 20–30 perc. A lépéseket sorban csináld, mindegyik lenyitható.

> Az útmutató most készül: egy JMGO projektoron lépésről lépésre végigpróbáljuk, utána jönnek a képek is.

## 0 · A Kodi telepítése (21.3, nem a Play Áruházból)

A Kodi 21-es változata kell, mert a JELLYNAS skin és a Kofin erre készült. A Play Áruházból telepített Kodi később magától 22-re frissülne, ezért **töltsd le innen**.

Ha a Play Áruházból már fent van a Kodi, előbb töröld (Beállítások › Alkalmazások › Kodi › Eltávolítás).

1. Telepítsd a **Downloader** appot (AFTVnews, narancssárga ikon) a Play Áruházból vagy a Fire TV áruházából.
2. Engedd meg neki az ismeretlen alkalmazások telepítését:
   - **Google TV / Android TV:** Beállítások › Rendszer › Névjegy › az **Android TV OS build** sorra kattints hétszer (fejlesztői mód), utána Beállítások › Alkalmazások › Biztonság és korlátozások › Ismeretlen források › Downloader: be. A menük neve gyártónként kicsit eltérhet.
   - **Fire TV:** Beállítások › Saját Fire TV › Fejlesztői beállítások › Ismeretlen alkalmazások telepítése › Downloader: be.
3. A Downloaderben írd be a címet, és nyomd meg a Go gombot:
   - `kodi.leone007.net/64` – a legtöbb mai eszközre (64 bites)
   - `kodi.leone007.net/32` – ha a 64 bites azt írja, hogy „Az alkalmazás nincs telepítve”, vagy régi Fire TV Stickre
4. Telepítés, majd a Downloaderben az APK-t törölheted (helyet szabadít fel).

## 1 · Kodi alapbeállítások

Beállítások (fogaskerék):

- **Felület › Megjelenés:** beállítási szint (bal alul) **Szakértő**.
- **Felület › Terület:** nyelv **Hungarian**, terület **Central Europe**.
- **Lejátszó › Nyelv:** elsődleges hangnyelv **English**, elsődleges feliratnyelv **Hungarian**.
- **Lejátszó › Videók:** képfrissítési gyakoriság beállítása: **Indításkor/leállításkor**.
- **Rendszer › Képernyő:** felbontás **1920x1080**. A filmek ettől még 4K-ban mennek, csak a menü fut gyorsabban.
- **Rendszer › Bővítmények:** **Ismeretlen források: be**, frissítés: bármely tárolóból.

## 2 · A JELLYNAS forrás

1. Beállítások › **Fájlkezelő** › **Forrás hozzáadása**.
2. A „&lt;Nincs&gt;” sorba írd be pontosan (a végén a perjellel):
   `https://kodi.leone007.net/kodi/`
3. A forrás neve: **JELLYNAS**, OK.

## 3 · Zipek telepítése, ebben a sorrendben

Bővítmények › **Telepítés ZIP-fájlból** › **JELLYNAS**:

1. `repository.jurialmunkey.zip`
2. `repository.kontell.zip`
3. `repository.jellynas.zip`
4. `script.service.ignoreforcedsubtitles.zip`
5. `script.keymapedit.zip` – nem kötelező, csak tartaléknak (lásd a 6. lépés végét)

Mindegyik után várd meg a jobb felső „telepítve” értesítést.

## 4 · Kofin és élő TV

Bővítmények › **Telepítés tárolóból**:

1. **Kofin** (Kontell tároló, Videó bővítmények): szervercím `https://media.leone007.net`, belépés **Quick Connecttel** (a kódot a Jellyfinben, a profilodnál hagyod jóvá). Várd meg, amíg a filmek és sorozatok beszinkronizálnak.
2. **Kofin PVR for Jellyfin** (Kontell tároló, PVR-kliensek): ugyanez a cím, szintén Quick Connect. A **Force remuxing** és a **Force transcoding** legyen **kikapcsolva**.
3. Beállítások › **PVR & Live TV** › **Műsorújság**:
    - **Alapértelmezett kiválasztási művelet:** **„Okos kiválasztás”** (a futó műsorra kattintva rögtön átkapcsol, a későbbin az infót hozza).
    - **Megjelenítendő elmúlt napok:** **0** (a műsorújság a mostani időponttól indul, nem lehet visszafelé elcsúszni benne).

> A Tvheadend HTSP klienst ne telepítsd, különben minden csatorna duplán lesz.

## 5 · JELLYNAS és a skin

Bővítmények › **Telepítés tárolóból** › JELLYNAS repository:

1. **JELLYNAS** (Videó bővítmények).
2. **Arctic Fuse 2 JELLYNAS** (Felület › Skinek). A függőségeket a Kodi magától behúzza. **Még ne válts rá**, ha megkérdezi.

## 6 · Menük, gombok, skinváltás

1. Beállítások › **Fájlkezelő**. Bal oldalt: **JELLYNAS › kodi-beall › addon_data**. Jobb oldalt: **Profilkönyvtár › addon_data**.
2. Bal oldalon a `script.skinvariables` mappán a **középső gomb hosszú nyomása** › **Másolás**, utána ugyanígy a `skin.arctic.fuse.2.jellynas` mappát. Felülírást engedélyezz.
3. **Utoljára** a gombkiosztás: bal oldalt lépj vissza a **kodi-beall**-ba, jobb oldalt a **Profilkönyvtár** gyökerébe (nem az addon_data alá), és a `keymaps` mappát másold át ugyanígy.
4. Beállítások › Felület › Megjelenés › **Skin: Arctic Fuse 2 JELLYNAS**, „Megtartod?” › **Igen**.
5. Indítsd újra a Kodit: ettől él a gombkiosztás.

Gyengébb eszközön (pl. Fire TV Stick) a menüszerkesztőben kapcsold ki az **Összes film** és **Összes sorozat** pontot.

> A `keymaps` mappa mindig az utolsó másolás legyen. A Kodi újraindítása után lép életbe: onnantól a középső gomb hosszú nyomása a kikapcsolás menüt hozza, nem a Másolás menüt, a helyi menü pedig a **jobb gomb hosszú nyomása**.

**Hosszú nyomások:** jobb = helyi menü, középső = kikapcsolás menü; lejátszás közben jobb = következő felirat, fel = felirat késleltetése, le = hang késleltetése, középső = lejátszási infó.

Ha a hosszú nyomások nem működnek (más gombkódú távirányító): Bővítmények › Programok › **Keymap Edit**, és ott kézzel kiosztod ugyanezeket.

> A Keymap Edit mentéskor felülírja a bemásolt gombkiosztást. Ha a hosszú nyomások működnek, ne ments benne semmit.

## 7 · Rotten Tomatoes értékelés (nem kötelező)

1. Kérj ingyenes kulcsot az `https://www.omdbapi.com/apikey.aspx` oldalon (a kulcsot mindenki magának kéri).
2. Bővítmények › Videó bővítmények › **TMDb Helper** › Beállítások › API-kulcsok › **OMDb API key**: írd be.
3. Ugyanitt töröld a TMDb Helper gyorsítótárát (cache), különben a régi, RT nélküli értékelések maradnak.

## ? · Ha valami nem megy

- **A Kodi nem lát semmit a JELLYNAS forrásban:** ellenőrizd a címet, `https://` az elején és `/kodi/` a végén.
- **„Az alkalmazás nincs telepítve” az APK-nál:** a 64 bites nem megy az eszközön, a `kodi.leone007.net/32` kell. Ha a Play Áruházas Kodi még fent van, előbb azt töröld.
- **Függőségi hiba a skin telepítésénél:** a jurialmunkey tárolóból tedd fel kézzel a hiányzó bővítményt, aztán telepítsd újra a skint.
- **Nincs élő TV:** nézd meg, hogy a Kofin PVR be van-e kapcsolva (Bővítmények › Saját bővítmények › PVR-kliensek), és hogy nincs-e mellette Tvheadend kliens.
- **Kérdés:** írj leone007-nek.
