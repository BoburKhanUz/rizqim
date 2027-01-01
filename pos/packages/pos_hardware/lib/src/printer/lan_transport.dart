import 'dart:async';
import 'dart:io';
import 'dart:typed_data';

import 'package:flutter/foundation.dart' show visibleForTesting;

import '../escpos/esc_pos_builder.dart';
import 'printer.dart';

/// Tarmoq printeri: har ish uchun yangi TCP ulanish (printer odatda bitta ulanishni qabul qiladi; ulanishni ochiq
/// ushlab tursak boshqa kassa chop eta olmaydi).
///
/// [checkPaperBeforePrint] yoqilgan bo'lsa yuborishdan oldin `DLE EOT` bilan qog'oz va qopqoq so'raladi: qog'oz
/// tugagan printerga marka "jim" yo'qolmasin. Javob bermaydigan printerda bu tekshiruv o'tkazib yuboriladi.
///
/// Javob bergan printerdan hujjatdan keyin ham so'raladi: yozuv tugagani faqat baytlar tizim buferiga tushganini
/// bildiradi. Ba'zi printer bitta ulanishda holatga faqat bir marta javob beradi: jim qolsa o'sha savol yangi
/// ulanishda yana bir marta beriladi. Unda ham javob kelmasa — `interrupted` (navbat o'zi qayta yubormaydi). Javob
/// nimani isbotlaydi:
///
/// * buyruqlarni tartib bilan bajaradigan printerda — hujjat printerga to'liq yetgan;
/// * holatga navbatsiz javob beradigan printerda — faqat aloqa uzilmagan;
/// * yangi ulanishdagi javob — faqat printer hujjatdan keyin ham ishlab turgani (hujjat to'liq yetganini emas);
/// * qog'oz chiqqanini hech qachon isbotlamaydi (faqat qog'oz tugagani yoki qopqoq ochilgani ko'rinadi).
class LanPrinterTransport implements PrinterTransport {
  LanPrinterTransport(
    this.target, {
    this.connectTimeout = const Duration(seconds: 3),
    this.writeTimeout = const Duration(seconds: 10),
    this.statusTimeout = const Duration(milliseconds: 800),
    this.checkPaperBeforePrint = true,
    this.language = PrinterLanguage.escpos,
  });

  final LanPrinterTarget target;

  /// TSPL printerga `DLE EOT` yuborilmaydi (buyruq oqimini buzadi): holat `ESC !?` bilan so'raladi.
  final PrinterLanguage language;
  final Duration connectTimeout;
  final Duration writeTimeout;
  final Duration statusTimeout;
  final bool checkPaperBeforePrint;

  /// Bitta ulanishda holatga bir marta javob beradigan printerlar. Umumiy: navbat sozlama kelganda transportni
  /// yangidan yaratadi.
  static final Set<LanPrinterTarget> _answerOnce = <LanPrinterTarget>{};

  /// Hujjati yozilgan, lekin printer hali o'qib bo'lmagan ulanishlar ([_linger]), eskisi birinchi.
  static final List<_Reader> _lingering = <_Reader>[];

  @visibleForTesting
  static int get lingering => _lingering.length;

  @visibleForTesting
  static const int maxLingering = 16;

  /// Navbatdagi mijoz oldida bir necha uzun rasmli hujjat turishi mumkin (har biri bir necha soniya).
  static const Duration _lingerLimit = Duration(minutes: 2);

  Future<Socket> _connect([Duration? timeout]) async {
    try {
      final Socket socket = await Socket.connect(
        target.host,
        target.port,
        timeout: timeout ?? connectTimeout,
      );
      socket.setOption(SocketOption.tcpNoDelay, true);
      return socket;
    } on SocketException catch (e) {
      throw PrinterException(
        PrinterErrorKind.offline,
        'Printerga ulanib bo\'lmadi (${target.host}:${target.port}): ${e.osError?.message ?? e.message}',
      );
    }
  }

  @override
  Future<void> send(Uint8List bytes) => _write(bytes, checkPaper: true);

  Future<void> _write(Uint8List bytes, {required bool checkPaper}) async {
    final Socket socket = await _connect();
    final _Reader reader = _Reader(socket);
    // The printer answered before the document: whatever breaks from then on leaves a part of it on paper
    var answers = false;
    var written = false;
    try {
      if (checkPaper && checkPaperBeforePrint) {
        final PrinterStatus s = await _query(socket, reader, statusTimeout);
        if (s == PrinterStatus.paperOut) {
          throw const PrinterException(
            PrinterErrorKind.paperOut,
            "Qog'oz tugadi. Yangi rulon qo'ying va qayta chop eting.",
          );
        }
        if (s == PrinterStatus.coverOpen) {
          throw const PrinterException(
            PrinterErrorKind.coverOpen,
            'Printer qopqog\'i ochiq. Yoping va qayta chop eting.',
          );
        }
        answers = s != PrinterStatus.unknown;
      }
      // A paper sent as a picture is taken by the printer at the speed it prints: a long one is not a silent printer
      final Duration limit =
          writeTimeout + Duration(seconds: bytes.length ~/ 10000);
      socket.add(bytes);
      await socket.flush().timeout(limit);
      written = true;
      if (answers) await _confirm(socket, reader, limit);
    } on TimeoutException {
      if (answers) throw _interrupted('printer javob bermay qoldi');
      throw const PrinterException(
        PrinterErrorKind.timeout,
        'Printer javob bermadi (vaqt tugadi).',
      );
    } on SocketException catch (e) {
      if (answers) throw _interrupted('printer bilan aloqa uzildi');
      throw PrinterException(
        PrinterErrorKind.offline,
        'Printer bilan aloqa uzildi: ${e.message}',
      );
    } finally {
      if (written && !answers) {
        await _close(socket);
        unawaited(_linger(socket, reader));
      } else {
        await reader.cancel();
        await _close(socket);
      }
    }
  }

  /// Boshqa kassa bilan band printer bizni navbatga qo'yadi: hujjatni keyin o'qiydi va eski savolga o'shanda javob
  /// beradi. To'liq yopilgan ulanishga kelgan javob ulanishni uzadi (TCP reset), printer o'qimaganini yo'qotadi. Shuning
  /// uchun faqat yuborish tomoni yopiladi, o'qish esa printer qo'yib yuborguncha davom etadi (navbat kutmaydi).
  static Future<void> _linger(Socket socket, _Reader reader) async {
    _lingering.add(reader);
    if (_lingering.length > maxLingering) _lingering.first.end();
    await reader.ended.timeout(_lingerLimit, onTimeout: () {});
    _lingering.remove(reader);
    await reader.cancel();
    socket.destroy();
  }

  /// Hujjatdan keyingi so'rov (nimani isbotlashi — sinf izohida).
  Future<void> _confirm(Socket socket, _Reader reader, Duration limit) async {
    final bool once = _answerOnce.contains(target);
    // (a printer may send its status by itself while it prints)
    reader.clear();
    // A known one is still asked here for a moment: that shows a broken connection, or that it does answer
    final Duration wait = once ? statusTimeout : limit;
    PrinterStatus? s = await _ask(
      socket,
      reader,
      wait,
    ).timeout(limit, onTimeout: () => null);
    if (s != null) {
      _answerOnce.remove(target);
    } else {
      if (reader.closed) throw _interrupted('printer bilan aloqa uzildi');
      // Many printers take one client at a time: the new connection waits until the printer lets go of this one
      await _close(socket);
      await reader.ended.timeout(statusTimeout, onTimeout: () {});
      await reader.cancel();
      // The full limit has passed already, unless the printer was known
      s = await _askAnew(once ? limit : connectTimeout);
      switch (s) {
        case PrinterStatus.ready || PrinterStatus.paperNearEnd:
          _answerOnce.add(target);
        case PrinterStatus.paperOut || PrinterStatus.coverOpen:
          break;
        default:
          throw _interrupted('printer javob bermay qoldi');
      }
    }
    if (s == PrinterStatus.paperOut) throw _interrupted("qog'oz tugadi");
    if (s == PrinterStatus.coverOpen) {
      throw _interrupted("printer qopqog'i ochiq");
    }
  }

  /// [_ask] yangi ulanishda, hammasi [wait] ichida. Oldingi mijoz bilan band printer ulanishni rad etishi yoki darhol
  /// yopishi mumkin: biroz kutib yana ulanadi.
  Future<PrinterStatus?> _askAnew(Duration wait) async {
    final DateTime deadline = DateTime.now().add(wait);
    Duration left() => deadline.difference(DateTime.now());
    while (left() > Duration.zero) {
      try {
        final Socket socket = await _connect(
          left() < connectTimeout ? left() : connectTimeout,
        );
        final _Reader reader = _Reader(socket);
        try {
          final PrinterStatus? s = await _ask(
            socket,
            reader,
            left(),
          ).timeout(wait, onTimeout: () => null);
          if (s != null || !reader.closed) return s;
        } finally {
          await reader.cancel();
          await _close(socket);
        }
      } on PrinterException {
        // (refused)
      } on SocketException {
        // (closed at once)
      }
      await Future<void>.delayed(const Duration(milliseconds: 200));
    }
    return null;
  }

  static PrinterException _interrupted(String why) => PrinterException(
    PrinterErrorKind.interrupted,
    "Hujjat to'liq chiqmagan bo'lishi mumkin: $why. Chiqqanini tekshirib, kerak bo'lsa qayta chop eting.",
  );

  @override
  Future<PrinterStatus> status() async {
    final Socket socket;
    try {
      socket = await _connect();
    } on PrinterException {
      return PrinterStatus.offline;
    }
    final _Reader reader = _Reader(socket);
    try {
      return await _query(socket, reader, statusTimeout);
    } on Object {
      return PrinterStatus.unknown;
    } finally {
      await reader.cancel();
      await _close(socket);
    }
  }

  /// Kassa qutisi qog'ozga bog'liq emas: qog'oz tugagan printer ham qutini ochadi (tekshiruvsiz yuboriladi).
  @override
  Future<void> openDrawer(Uint8List kickBytes) =>
      _write(kickBytes, checkPaper: false);

  @override
  Future<void> close() async {}

  /// [_ask]; javob bo'lmasa — [PrinterStatus.unknown].
  Future<PrinterStatus> _query(
    Socket socket,
    _Reader reader,
    Duration wait,
  ) async => await _ask(socket, reader, wait) ?? PrinterStatus.unknown;

  /// `DLE EOT 2` (offline sababi) va `DLE EOT 4` (qog'oz sensori); TSPL printerda — `ESC !?` (bitta bayt,
  /// [parseTsplStatus]). Javob kelmadi — `null`.
  Future<PrinterStatus?> _ask(
    Socket socket,
    _Reader reader,
    Duration wait,
  ) async {
    final bool tspl = language == PrinterLanguage.tspl;
    socket.add(
      tspl
          ? const <int>[0x1B, 0x21, 0x3F]
          : (EscPosBuilder()
                  ..statusRequest(2)
                  ..statusRequest(4))
                .build(),
    );
    await socket.flush();
    final List<int>? answer = await reader.take(tspl ? 1 : 2, wait);
    if (answer == null) return null;
    return tspl
        ? parseTsplStatus(answer[0])
        : parseStatusBytes(offline: answer[0], paper: answer[1]);
  }

  Future<void> _close(Socket socket) async {
    try {
      await socket.close().timeout(const Duration(seconds: 2));
    } on Object {
      socket.destroy();
    }
  }
}

/// TSPL `ESC !?` javobi (bitta bayt, bitlar): 0x00 tayyor; 0x01 bosh ochiq; 0x02 qog'oz tiqilgan; 0x04 qog'oz tugadi;
/// 0x08 lenta tugadi; 0x10 to'xtatilgan; 0x20 chop etilmoqda; 0x40 qopqoq ochiq; 0x80 boshqa xato.
PrinterStatus parseTsplStatus(int status) {
  if (status & 0x04 != 0) return PrinterStatus.paperOut;
  if (status & 0x41 != 0) return PrinterStatus.coverOpen;
  if (status & 0x8A != 0) return PrinterStatus.error;
  return PrinterStatus.ready;
}

/// `DLE EOT 2` va `DLE EOT 4` javoblaridan holat (Epson ESC/POS hujjati):
/// offline: bit 2 — qopqoq ochiq, bit 5 — qog'oz tugab to'xtadi, bit 6 — xato;
/// paper: bit 2–3 — qog'oz tugayapti, bit 5–6 — qog'oz tugadi.
PrinterStatus parseStatusBytes({required int offline, required int paper}) {
  // Har javobda bit 1 va 4 doim 1, bit 0 va 7 doim 0 bo'lishi kerak; bo'lmasa bu holat javobi emas
  bool valid(int b) => (b & 0x93) == 0x12;
  if (!valid(offline) || !valid(paper)) return PrinterStatus.unknown;
  if (paper & 0x60 != 0 || offline & 0x20 != 0) return PrinterStatus.paperOut;
  if (offline & 0x04 != 0) return PrinterStatus.coverOpen;
  if (offline & 0x40 != 0) return PrinterStatus.error;
  if (paper & 0x0C != 0) return PrinterStatus.paperNearEnd;
  return PrinterStatus.ready;
}

/// Soketdan kelgan baytlarni yig'adi (holat javobi uchun).
class _Reader {
  _Reader(Socket socket) {
    // (a reset is seen by the reads and writes themselves)
    socket.done.ignore();
    _sub = socket.listen(
      (Uint8List data) {
        _buffer.addAll(data);
        _wake();
      },
      onError: (Object _) => _wake(),
      onDone: end,
      cancelOnError: false,
    );
  }

  late final StreamSubscription<Uint8List> _sub;
  final List<int> _buffer = <int>[];
  bool _done = false;
  final Completer<void> _ended = Completer<void>();
  Completer<void>? _waiter;

  void end() {
    _done = true;
    if (!_ended.isCompleted) _ended.complete();
    _wake();
  }

  void _wake() {
    final Completer<void>? w = _waiter;
    _waiter = null;
    if (w != null && !w.isCompleted) w.complete();
  }

  /// Ulanish yopilgan yoki uzilgan.
  bool get closed => _done;
  Future<void> get ended => _ended.future;

  void clear() => _buffer.clear();

  Future<List<int>?> take(int count, Duration timeout) async {
    final DateTime deadline = DateTime.now().add(timeout);
    while (_buffer.length < count && !_done) {
      final Duration left = deadline.difference(DateTime.now());
      if (left <= Duration.zero) return null;
      final Completer<void> w = _waiter = Completer<void>();
      try {
        await w.future.timeout(left);
      } on TimeoutException {
        return null;
      }
    }
    if (_buffer.length < count) return null;
    final List<int> out = _buffer.sublist(0, count);
    _buffer.removeRange(0, count);
    return out;
  }

  Future<void> cancel() => _sub.cancel();
}
