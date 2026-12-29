import 'package:dio/dio.dart';
import 'package:rizqim_api/rizqim_api.dart' show ApiException;

import '../models/enums.dart';
import '../models/json.dart';

/// How a request ended when it did not end well.
enum ApiFailure {
  /// No answer (no connection, a timeout, a session that could not be refreshed): the server may have done it.
  network,

  /// 5xx.
  server,

  /// 429 ([PartnerException.retryAfter]).
  rateLimited,

  /// 401 and the session is really over: everything of the person is gone from the phone, sign in again.
  unauthorized,

  /// The request belonged to a session that ended while it was under way: its answer is nobody's.
  sessionEnded,

  /// A 4xx: the server's final answer ([PartnerException.reason], [PartnerException.message]).
  refused,

  /// An answer that is not the API's (a Wi-Fi sign-in page).
  unexpected,
}

/// A failed request of the partner app.
class PartnerException implements Exception {
  const PartnerException({
    required this.failure,
    this.message = '',
    this.statusCode,
    this.reason = PartnerRefusal.unknown,
    this.reasonCode,
    this.data = const <String, Object?>{},
    this.errors = const <String, List<String>>{},
    this.retryAfter,
  });

  static const PartnerException ended = PartnerException(
    failure: ApiFailure.sessionEnded,
  );

  factory PartnerException.from(Object error) {
    if (error is PartnerException) return error;
    Object? cause = error;
    ApiException? api;
    if (error is ApiException) {
      api = error;
      cause = error.cause;
    }
    if (cause is DioException && cause.error is ApiException) {
      api = cause.error! as ApiException;
    }
    if (api != null && api.isSessionChanged) return ended;
    final Response<Object?>? response = cause is DioException
        ? cause.response
        : null;
    if (response != null) return PartnerException.fromResponse(response);
    if (api != null && api.statusCode != null) {
      return PartnerException(
        failure: _failureOf(api.statusCode!),
        statusCode: api.statusCode,
        message: api.message,
        reason: PartnerRefusal.parse(api.reason),
        reasonCode: api.reason,
        errors: api.errors,
        retryAfter: api.retryAfter,
      );
    }
    if (cause is DioException || (api != null && api.isNetworkError)) {
      return const PartnerException(failure: ApiFailure.network);
    }
    return const PartnerException(failure: ApiFailure.unexpected);
  }

  factory PartnerException.fromResponse(Response<Object?> response) {
    final int status = response.statusCode ?? 0;
    final Json? body = jsonOf(response.data);
    // `data` is an object; older refusals send a list: read as empty
    final Json data = jsonOf(body?['data']) ?? const <String, Object?>{};
    final Object? errors = body?['errors'] ?? data['errors'];
    final int? retry =
        int.tryParse(response.headers.value('retry-after') ?? '') ??
        intOf(data['retry_after']);
    return PartnerException(
      failure: _failureOf(status, isApi: body != null),
      statusCode: status,
      message: stringOf(body?['message']) ?? '',
      reason: PartnerRefusal.parse(data['reason']),
      reasonCode: stringOf(data['reason']),
      data: data,
      errors: <String, List<String>>{
        if (errors is Map)
          for (final MapEntry<Object?, Object?> e in errors.entries)
            '${e.key}': stringsOf(e.value),
      },
      retryAfter: retry == null ? null : Duration(seconds: retry),
    );
  }

  static ApiFailure _failureOf(int status, {bool isApi = true}) =>
      switch (status) {
        401 => ApiFailure.unauthorized,
        429 => ApiFailure.rateLimited,
        >= 500 => ApiFailure.server,
        // A page of something in between proves nothing about the order
        >= 400 when isApi => ApiFailure.refused,
        _ => ApiFailure.unexpected,
      };

  final ApiFailure failure;
  final int? statusCode;

  /// The server's text (Uzbek); empty when there was no answer.
  final String message;
  final PartnerRefusal reason;

  /// `data.reason` as written, also when [reason] is `unknown`.
  final String? reasonCode;
  final Json data;
  final Map<String, List<String>> errors;
  final Duration? retryAfter;

  /// 403: this account may not. The only answer that takes something away from it; any other 4xx (a route that is not
  /// there yet, a request this build gets wrong) is a mistake between the app and the server and is only told.
  bool get isForbidden => failure == ApiFailure.refused && statusCode == 403;

  /// The same request may be sent again later.
  bool get isTransient => switch (failure) {
    ApiFailure.network ||
    ApiFailure.server ||
    ApiFailure.rateLimited ||
    ApiFailure.unexpected => true,
    _ => false,
  };

  /// A change that ended so was made or not: only reading again tells. A limit and "the SMS did not leave" are answers.
  bool get leavesUnsure =>
      isTransient &&
      failure != ApiFailure.rateLimited &&
      reason != PartnerRefusal.smsFailed;

  /// 409 `stale`: what the order is now.
  String? get currentStatus => stringOf(data['status']);
  String? get currentStatusLabel => stringOf(data['status_label']);

  /// 409 `cash_limit`: what the courier pays in before the order goes out, the server's decimal string.
  String? get cashDue => stringOf(data['due']);

  /// 409 `cash_limit`: the order has no courier yet; [courierId] is only the one the server would have chosen.
  bool get assignFirst => data['assign_first'] == true;

  /// 409 `cash_limit`: who pays in.
  int? get courierId => intOf(data['courier_id']);

  /// 409 `last_listener`: the branches nobody else hears.
  List<String> get branches => <String>[
    for (final Json b in jsonListOf(data['branches'])) ?stringOf(b['name']),
  ];

  @override
  String toString() =>
      'PartnerException(${failure.name}, $statusCode, ${reasonCode ?? '-'})';
}
