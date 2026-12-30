import 'package:pos_data/pos_data.dart';

/// Qabul qilingan onlayn buyurtma haqida oshxona nimani, qayerdan ko'radi (POS_SPEC 2.11; L sharh 2 #1): faqat bor
/// narsa aytiladi. Eski server ([outputs] bo'sh) — bo'sh matn.
String acceptedOutputText(
  List<PosStationOutput> outputs, {
  required String? thisDevice,
  PosPickupTime? pickup,
}) {
  if (outputs.isEmpty) return '';
  final List<PosStationOutput> silent = <PosStationOutput>[
    for (final PosStationOutput o in outputs)
      if (o.silent) o,
  ];
  if (silent.length == outputs.length) {
    return "Oshxonada ekran ham, printer ham yo'q: buyurtmani oshxonaga o'zingiz ayting.";
  }
  final List<String> parts = <String>[];
  if (pickup != null && pickup.waiting) {
    parts.add('Oshxonaga olib ketish vaqtiga qarab, keyinroq yuboriladi.');
  } else {
    final Iterable<PosStationOutput> paper = outputs.where(
      (PosStationOutput o) => o.paper,
    );
    final bool here = paper.any(
      (PosStationOutput o) => o.tillUuid == thisDevice,
    );
    final Set<String> others = <String>{
      for (final PosStationOutput o in paper)
        if (o.tillUuid != thisDevice) o.tillName ?? 'boshqa kassa',
    };
    if (here) parts.add('Oshxona cheki shu kassadan chiqadi.');
    if (others.isNotEmpty) {
      parts.add(
        'Oshxona cheki «${others.join('», «')}» kassasidan chiqadi; chiqmasa, shu yerda xabar chiqadi.',
      );
    }
    if (parts.isEmpty) parts.add("Oshxona ekranida ko'rinadi.");
  }
  if (silent.isNotEmpty) parts.add(silentStationsText(silent));
  return parts.join(' ');
}

/// "«Mangal»: ekran ham, printer ham yo'q…"; sexi ko'rsatilmagan taomlar hech qayerda chiqmasa — ular ham (LR sharhi C1).
String silentStationsText(List<PosStationOutput> silent) {
  final Iterable<PosStationOutput> stations = silent.where(
    (PosStationOutput o) => o.stationId != null,
  );
  return <String>[
    if (stations.isNotEmpty)
      '«${stations.map((PosStationOutput o) => o.label).join('», «')}»: ekran ham, printer ham '
          "yo'q, u yerga buyurtmani o'zingiz ayting.",
    if (stations.length < silent.length) "Sexi ko'rsatilmagan taomlar oshxonada hech qayerda chiqmaydi: ularni o'zingiz ayting.",
  ].join(' ');
}

/// Filialda oshxona ekrani yoki printeri bor, lekin shu sexlarda hech biri yo'q. Hech narsa ulanmagan filialda bo'sh:
/// u yerda oshxona boshqacha ishlaydi.
List<PosStationOutput> silentStations(List<PosStationOutput> outputs) =>
    outputs.every((PosStationOutput o) => o.silent)
    ? const <PosStationOutput>[]
    : <PosStationOutput>[
        for (final PosStationOutput o in outputs)
          if (o.silent) o,
      ];
