# RIZQIM agentlari: javob namunalari

`/api/v1/agents/*` (agentlar Mini Appi, nomi `agents.` bilan boshlanadi) va Boshqaruv markazining Agentlar bo'limi (`admin.` bilan)
javoblari. Ikkala mijoz ilovasi shu fayllarga qarab quriladi va ularning testlari shulardan javob beradi.

- Fayl nomi: `<nima>[.<holati>].json`, radlar `<nima>.<status>.<reason>.json`.
- Fayl ichi: `name`, `request` (`method`, `path`, `query`, `headers`, `body`), `status`, `response` (to'liq javob), `note`.
- Kalit har doim bor: qiymati yo'q bo'lsa `null`. Pul ikki xonali matn, vaqt ISO 8601, kun `YYYY-MM-DD`.
- Javoblarning shakli: `backend/app/Domain/Agents/Http/AgentShapes.php` va `AdminAgentShapes.php`. Radlarning so'zi va o'zbekcha gapi:
  `backend/app/Domain/Agents/Enums/AgentReason.php`. Uchalasi bir-biriga mosligini `AgentContractTest` tekshiradi.
- Ismlar, telefonlar, narxlar, foizlar, muddatlar va sonlarning hammasi o'ylab topilgan: bu yerga ish rejasidagi haqiqiy son
  yozilmaydi (repo hammaga ochiq).
