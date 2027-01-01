import 'dart:async';
import 'dart:io';
import 'dart:math';
import 'dart:typed_data';

import '../escpos/code_page.dart';
import '../escpos/esc_pos_decoder.dart';
import '../tspl/tspl_decoder.dart';

/// Emulyatorga kelgan bitta ulanish (bitta chop etish).
class EmulatedPrint {
  EmulatedPrint(this.bytes, this.codePage);

  final Uint8List bytes;
  final EscPosCodePage codePage;

  EscPosDocument get document => EscPosDocument.parse(bytes, initial: codePage);

  /// TSPL (label printer) sifatida: yorliq buyruqlari va emulyatorning "chizishi" ([TsplDocument.render]).
  TsplDocument get label => TsplDocument.parse(bytes);
}

/// LAN (raw TCP 9100) ESC/POS printer emulyatori: testlarda va printer yo'q kompyuterda sinash uchun.
///
/// * Har TCP ulanish — bitta [EmulatedPrint] (ulanish yopilganda [prints] ga qo'shiladi);
/// * `DLE EOT 1/2/4` so'roviga printer kabi bitta bayt bilan javob beradi ([paperOut], [paperNearEnd],
///   [coverOpen] ga qarab; [answerStatus] `false` — javob bermaydigan arzon printer; [answerStatusOnce] — har
///   ulanishda faqat birinchi so'rovga javob beradigan printer);
/// * [oneAtATime] — mijozlarni navbatga qo'yadi: bittasi tugamaguncha keyingisi o'qilmaydi;
/// * [refuseConnections] — ulanishni darhol yopadi (o'chiq printerga o'xshash);
/// * [dropAfter] — shuncha baytdan keyin ulanishni uzadi (chop etish o'rtasida o'chgan printer).
///
/// ```dart
/// final emu = await LanPrinterEmulator.start();
/// final target = LanPrinterTarget('127.0.0.1', port: emu.port);
/// ```
class LanPrinterEmulator {
  LanPrinterEmulator._(this._server, this.codePage) {
    _clients = _server.listen(_accept);
  }

  /// [port] 0 — bo'sh port tanlanadi ([LanPrinterEmulator.port]).
  static Future<LanPrinterEmulator> start({
    int port = 0,
    InternetAddress? address,
    EscPosCodePage codePage = EscPosCodePage.cp866,
  }) async {
    final ServerSocket server = await ServerSocket.bind(
      address ?? InternetAddress.loopbackIPv4,
      port,
    );
    return LanPrinterEmulator._(server, codePage);
  }

  final ServerSocket _server;
  late final StreamSubscription<Socket> _clients;
  final EscPosCodePage codePage;
  final List<EmulatedPrint> prints = <EmulatedPrint>[];
  final StreamController<EmulatedPrint> _printed =
      StreamController<EmulatedPrint>.broadcast();
  final Set<Socket> _open = <Socket>{};

  bool paperOut = false;
  bool paperNearEnd = false;
  bool coverOpen = false;

  /// TSPL printer: qog'oz tiqilgan (`ESC !?` javobi, bit 0x02).
  bool jammed = false;
  bool answerStatus = true;
  bool answerStatusOnce = false;

  /// Ulanishlar soni (status so'rovlari ham ulanish).
  int connections = 0;

  /// Bir paytda ochiq turgan ulanishlarning eng ko'pi (ko'p printer bitta mijozni qabul qiladi).
  int mostAtOnce = 0;
  bool refuseConnections = false;

  /// Bitta mijoz: keyingilari navbatda turadi (ulangan, lekin baytlari hali o'qilmaydi).
  bool oneAtATime = false;

  /// Har bo'lakdan keyingi kutish: qog'ozga chiqish tezligida o'qiydigan printer.
  Duration? chunkPause;
  int? dropAfter;

  /// Shuncha baytdan keyin qog'oz tugaydi.
  int? paperOutAfter;

  int get port => _server.port;
  InternetAddress get address => _server.address;

  /// Har tugagan ulanish.
  Stream<EmulatedPrint> get printed => _printed.stream;

  /// Keyingi chop etishni kutadi.
  Future<EmulatedPrint> next({Duration timeout = const Duration(seconds: 5)}) =>
      printed.first.timeout(timeout);

  void _accept(Socket socket) {
    if (refuseConnections) {
      socket.destroy();
      return;
    }
    connections++;
    // (an answer to a client that is gone)
    socket.done.ignore();
    final Completer<void> gone = Completer<void>();
    if (oneAtATime) _clients.pause(gone.future);
    void letGo() {
      _open.remove(socket);
      socket.destroy();
      if (!gone.isCompleted) gone.complete();
    }

    _open.add(socket);
    mostAtOnce = max(mostAtOnce, _open.length);
    final Set<int> answered = <int>{};
    final BytesBuilder data = BytesBuilder(copy: false);
    // A request may come split between two chunks
    List<int> tail = const <int>[];
    late final StreamSubscription<Uint8List> reading;
    reading = socket.listen(
      (Uint8List chunk) {
        data.add(chunk);
        if (chunkPause case final Duration d) {
          reading.pause(Future<void>.delayed(d));
        }
        final int? limit = dropAfter;
        if (limit != null && data.length >= limit) {
          letGo();
          return;
        }
        if (data.length >= (paperOutAfter ?? data.length + 1)) paperOut = true;
        tail = _answerStatusRequests(socket, answered, <int>[
          ...tail,
          ...chunk,
        ]);
      },
      onDone: () {
        letGo();
        final EmulatedPrint p = EmulatedPrint(data.takeBytes(), codePage);
        prints.add(p);
        if (!_printed.isClosed) _printed.add(p);
      },
      onError: (Object _) {
        letGo();
      },
      cancelOnError: true,
    );
  }

  /// Returns the bytes that may be the start of the next request.
  List<int> _answerStatusRequests(
    Socket socket,
    Set<int> answered,
    List<int> chunk,
  ) {
    if (!answerStatus) return const <int>[];
    void answer(int question, int? byte) {
      final bool again = !answered.add(question);
      if (byte != null && !(again && answerStatusOnce)) {
        socket.add(<int>[byte]);
      }
    }

    var i = 0;
    while (i + 2 < chunk.length) {
      // TSPL: ESC ! ? (bitta bayt)
      if (chunk[i] == 0x1B && chunk[i + 1] == 0x21 && chunk[i + 2] == 0x3F) {
        answer(
          0x1B,
          (paperOut ? 0x04 : 0) | (coverOpen ? 0x01 : 0) | (jammed ? 0x02 : 0),
        );
        i += 3;
      } else if (chunk[i] == 0x10 && chunk[i + 1] == 0x04) {
        answer(chunk[i + 2], statusByte(chunk[i + 2]));
        i += 3;
      } else {
        i++;
      }
    }
    return chunk.sublist(i);
  }

  /// `DLE EOT n` javobi (Epson bit tartibi: bit 1 va 4 doim 1).
  int? statusByte(int n) {
    const int base = 0x12;
    switch (n) {
      case 1:
        return base | ((paperOut || coverOpen) ? 0x08 : 0); // offline
      case 2:
        return base | (coverOpen ? 0x04 : 0) | (paperOut ? 0x20 : 0);
      case 3:
        return base;
      case 4:
        return base | (paperOut ? 0x60 : 0) | (paperNearEnd ? 0x0C : 0);
    }
    return null;
  }

  Future<void> stop() async {
    for (final Socket s in _open.toList()) {
      s.destroy();
    }
    await _server.close();
    await _printed.close();
  }
}
