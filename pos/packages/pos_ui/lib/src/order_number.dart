/// "raqam 21": buyurtmaning kunlik raqami. Oshxona cheki va schyotda buyurtma shu raqam bilan chiqadi ("#21").
String orderNumberLabel(int number) => 'raqam $number';

/// "Raqam 21": stolsiz buyurtmalar ro'yxatida qator sarlavhasi.
String orderNumberTitle(int number) => 'Raqam $number';

/// Stolsiz buyurtma sarlavhasi: "Raqam 21 · Olib ketish". Raqam boshida: tor joyda matnning oxiri kesiladi.
String numberedPlace(String place, int? number) =>
    number == null ? place : '${orderNumberTitle(number)} · $place';
