import 'package:dio/dio.dart';

import 'client_error_reporter.dart';

/// Sends a batch through the app's `RizqimClient` dio with the courier's own session token (`POST /client-errors`:
/// the endpoint of the apps that have no terminal token; with a `Bearer` token the report is tied to that user and
/// their store). Any HTTP status is returned (never thrown), so the reporter decides.
ClientErrorTransport dioClientErrorTransport(Dio dio) {
  return (List<Map<String, Object?>> reports, String key) async {
    final Response<Object?> r = await dio.post<Object?>(
      '/v1/client-errors',
      data: <String, Object?>{'reports': reports},
      options: Options(
        headers: <String, Object?>{'Idempotency-Key': key},
        validateStatus: (int? _) => true,
        sendTimeout: const Duration(seconds: 10),
        receiveTimeout: const Duration(seconds: 10),
      ),
    );
    return r.statusCode ?? 0;
  };
}
