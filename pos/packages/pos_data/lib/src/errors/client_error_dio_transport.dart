import 'package:dio/dio.dart';
import 'package:rizqim_api/rizqim_api.dart';

import 'client_error_reporter.dart';

/// Sends a batch with the terminal's own token (`auth:device`) through the app's [RizqimClient] dio. Any HTTP status
/// is returned (never thrown), so the reporter decides; the auth interceptor's 401 handling is not triggered.
ClientErrorTransport dioClientErrorTransport(Dio dio) {
  return (List<Map<String, Object?>> reports, String key) async {
    final Response<Object?> r = await dio.post<Object?>(
      '/v1/pos/client-errors',
      // the body of the generated V1PosClientErrorsRequestBody (the model is not exported by rizqim_api)
      data: <String, Object?>{'reports': reports},
      options: scoped(
        AuthScope.terminal,
        Options(
          headers: <String, Object?>{'Idempotency-Key': key},
          validateStatus: (int? _) => true,
          sendTimeout: const Duration(seconds: 10),
          receiveTimeout: const Duration(seconds: 10),
        ),
      ),
    );
    return r.statusCode ?? 0;
  };
}
