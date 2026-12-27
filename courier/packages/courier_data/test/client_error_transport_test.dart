import 'dart:convert';

import 'package:courier_data/courier_data.dart';
import 'package:dio/dio.dart';
import 'package:test/test.dart';

class _Adapter implements HttpClientAdapter {
  _Adapter(this.status);

  final int status;
  final List<RequestOptions> requests = <RequestOptions>[];

  @override
  Future<ResponseBody> fetch(
    RequestOptions options,
    Stream<List<int>>? requestStream,
    Future<void>? cancelFuture,
  ) async {
    requests.add(options);
    return ResponseBody.fromString(
      jsonEncode(<String, Object?>{'success': status < 300}),
      status,
      headers: <String, List<String>>{
        Headers.contentTypeHeader: <String>[Headers.jsonContentType],
      },
    );
  }

  @override
  void close({bool force = false}) {}
}

void main() {
  test(
    'a batch goes to POST /v1/client-errors with its Idempotency-Key',
    () async {
      final _Adapter adapter = _Adapter(202);
      final Dio dio = Dio(BaseOptions(baseUrl: 'https://api.test/api'))
        ..httpClientAdapter = adapter;
      final int status = await dioClientErrorTransport(dio)(
        <Map<String, Object?>>[
          <String, Object?>{
            'app': CourierErrorApp.courier,
            'type': 'StateError',
          },
        ],
        'key-1',
      );
      expect(status, 202);
      final RequestOptions sent = adapter.requests.single;
      expect(sent.method, 'POST');
      expect(sent.uri.path, '/api/v1/client-errors');
      expect(sent.headers['Idempotency-Key'], 'key-1');
      expect((sent.data as Map<String, Object?>)['reports'], hasLength(1));
    },
  );

  test('a refusal is returned as its status, never thrown', () async {
    for (final int code in <int>[401, 422, 429, 503]) {
      final Dio dio = Dio(BaseOptions(baseUrl: 'https://api.test/api'))
        ..httpClientAdapter = _Adapter(code);
      expect(
        await dioClientErrorTransport(dio)(<Map<String, Object?>>[], 'k'),
        code,
      );
    }
  });
}
