import 'dart:async';
import 'dart:convert';

import 'package:dio/dio.dart';

import 'fake_pos_state.dart';

/// Dio adapteri: so'rovlarga [FakePosState] javob beradi (`RizqimClient(dio: Dio()..httpClientAdapter = adapter)`).
class FakePosAdapter implements HttpClientAdapter {
  FakePosAdapter({FakePosState? state, DateTime Function()? clock})
    : state = state ?? FakePosState(clock: clock);

  final FakePosState state;

  /// Hamma kelgan so'rovlar (sarlavhalar va tana bilan).
  final List<RequestOptions> requests = <RequestOptions>[];

  /// Hamma so'rov tarmoq xatosi bilan tugaydi.
  bool offline = false;

  /// Berilsa va `null` qaytarmasa — shu javob ([state] chaqirilmaydi).
  FakeResponse? Function(RequestOptions options)? respond;

  /// Berilsa, o'zgartiruvchi so'rovlar shu tugaguncha javob kutadi (yuklanish holatini ko'rish uchun).
  Completer<void>? hold;

  /// A request whose path contains the key (a `GET` too) is answered only when its completer is done: one slow endpoint
  /// beside the others.
  final Map<String, Completer<void>> holdPaths = <String, Completer<void>>{};

  /// Berilsa, [offline] paytida chiqqan so'rov xatosi shu tugaguncha qaytmaydi (dio interceptorlari ushlab turgandek: so'rov
  /// internetsiz chiqdi, javobi hali yo'lda).
  Completer<void>? holdOffline;

  Iterable<RequestOptions> to(String method, Pattern path) => requests.where(
    (RequestOptions r) => r.method == method && r.uri.path.contains(path),
  );

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<List<int>>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    requests.add(options);
    if (offline) {
      final Completer<void>? back = holdOffline;
      if (back != null) await back.future;
      throw DioException.connectionError(
        requestOptions: options,
        reason: 'offline',
      );
    }
    FakeResponse? response = respond?.call(options);
    final Completer<void>? gate = hold;
    if (response == null && gate != null && options.method != 'GET') {
      await gate.future;
    }
    for (final MapEntry<String, Completer<void>> h in holdPaths.entries) {
      if (options.uri.path.contains(h.key)) await h.value.future;
    }
    final String? auth = options.headers['Authorization'] as String?;
    response ??= state.handle(
      options.method,
      options.uri.path,
      options.uri.queryParameters,
      options.data,
      auth?.replaceFirst('Bearer ', ''),
      idempotencyKey: options.headers['Idempotency-Key'] as String?,
      ifNoneMatch: options.headers['If-None-Match'] as String?,
    );
    return ResponseBody.fromString(
      response.status == 304 ? '' : jsonEncode(response.body),
      response.status,
      headers: <String, List<String>>{
        Headers.contentTypeHeader: <String>[Headers.jsonContentType],
        // As the real server: every answer carries its time (audit F9: the till learns it, PosHttp.onServerTime)
        if (sendDate) 'date': <String>[httpDate(state.now())],
        for (final MapEntry<String, String> h in response.headers.entries)
          h.key.toLowerCase(): <String>[h.value],
      },
    );
  }

  /// The answers carry the server's `Date` header ([FakePosState.now]).
  bool sendDate = true;

  /// An HTTP `Date` header value (`Thu, 22 Oct 2026 13:00:00 GMT`).
  static String httpDate(DateTime at) {
    final DateTime t = at.toUtc();
    String two(int n) => n.toString().padLeft(2, '0');
    const List<String> days = <String>[
      'Mon',
      'Tue',
      'Wed',
      'Thu',
      'Fri',
      'Sat',
      'Sun',
    ];
    const List<String> months = <String>[
      'Jan',
      'Feb',
      'Mar',
      'Apr',
      'May',
      'Jun',
      'Jul',
      'Aug',
      'Sep',
      'Oct',
      'Nov',
      'Dec',
    ];
    return '${days[t.weekday - 1]}, ${two(t.day)} ${months[t.month - 1]} ${t.year} '
        '${two(t.hour)}:${two(t.minute)}:${two(t.second)} GMT';
  }

  @override
  void close({bool force = false}) {}
}
