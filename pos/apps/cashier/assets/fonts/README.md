# Shriftlar

Montserrat 600 va 800: kassadagi qog'ozlar ("Chiroyli" harflar) uchun. Litsenziya: SIL OFL 1.1 (`OFL.txt`).
Manba: npm `@expo-google-fonts/montserrat` 0.4.2. Fayllarda faqat lotin, kirill, raqam va belgilar qoldirilgan; qayta
yaratish (`pip install fonttools`, `<paket>` — ochilgan npm paketi):

```bash
for f in 600SemiBold/Montserrat_600SemiBold:Montserrat-SemiBold 800ExtraBold/Montserrat_800ExtraBold:Montserrat-ExtraBold; do
  pyftsubset "<paket>/${f%%:*}.ttf" --output-file="${f##*:}.ttf" \
    --layout-features=kern,mark,mkmk,ccmp,tnum --name-IDs=0,1,2,3,4,5,6,13,14,16,17 \
    --unicodes=U+0020-007E,U+00A0-017F,U+018F,U+0259,U+02BB,U+02BC,U+0400-052F,U+2010-2026,U+2030,U+2032,U+2033,U+2039,U+203A,U+20AC,U+20BD,U+2116,U+2122,U+2190-2193,U+2212,U+2215,U+2248,U+2260,U+2264,U+2265
done
```
