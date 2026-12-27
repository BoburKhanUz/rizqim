import 'dart:async';
import 'dart:convert';
import 'dart:io';

/// The world outside the server for scripts/partner-e2e.sh: Google's sign-in and FCM, and the SMS gateway. It writes
/// down what it was given ([_journal], read by the tests) and passes nothing on. The second port is the proxy every
/// process of the stack is told to use for anything that is not on this machine: whoever comes there wanted to call out
/// (`GET /strangers`), and is refused.
///
/// Usage: dart bin/outside.dart (port) (port of the proxy)
Future<void> main(List<String> args) async {
  final HttpServer server = await HttpServer.bind(
    '127.0.0.1',
    int.parse(args[0]),
  );
  final HttpServer proxy = await HttpServer.bind(
    '127.0.0.1',
    int.parse(args[1]),
  );
  final List<String> strangers = <String>[];
  unawaited(
    proxy.forEach((HttpRequest r) {
      // CONNECT host:port, or a whole address for plain HTTP
      strangers.add('${r.method} ${r.headers.host ?? ''} ${r.uri.host}');
      r.response.statusCode = HttpStatus.forbidden;
      unawaited(r.response.close());
    }),
  );
  await for (final HttpRequest r in server) {
    unawaited(_answer(r, strangers));
  }
}

/// `{kind: push|sms|refused, to, body, at}`, in the order they came.
final List<Map<String, Object?>> _journal = <Map<String, Object?>>[];
final RegExp _send = RegExp(r'^/v1/projects/partner-e2e/messages:send$');
const String _access = 'e2e-access';

Future<void> _answer(HttpRequest r, List<String> strangers) async {
  final String body = await utf8.decodeStream(r);
  int status = 200;
  Object? answer;
  void note(String kind, Object? to, Object? what) =>
      _journal.add(<String, Object?>{
        'kind': kind,
        'to': to,
        'body': what,
        'at': DateTime.now().toUtc().toIso8601String(),
      });
  try {
    final String path = r.uri.path;
    if (r.method == 'GET' && path == '/journal') {
      final int from = int.parse(r.uri.queryParameters['from'] ?? '0');
      answer = _journal.sublist(from.clamp(0, _journal.length));
    } else if (r.method == 'GET' && path == '/strangers') {
      answer = strangers;
    } else if (r.method == 'POST' && path == '/token') {
      // The assertion is signed with the key of this run
      final Map<String, String> form = Uri.splitQueryString(body);
      final bool jwt = (form['assertion'] ?? '').split('.').length == 3;
      status = jwt ? 200 : 400;
      answer = jwt
          ? <String, Object?>{
              'access_token': _access,
              'expires_in': 3600,
              'token_type': 'Bearer',
            }
          : <String, Object?>{'error': 'invalid_grant'};
    } else if (r.method == 'POST' && _send.hasMatch(path)) {
      if (r.headers.value('authorization') != 'Bearer $_access') {
        status = 401;
        note('refused', null, 'FCM without the access token');
      } else {
        final Map<String, Object?> m =
            (jsonDecode(body) as Map<String, Object?>)['message']!
                as Map<String, Object?>;
        note('push', m['token'], m);
        answer = <String, Object?>{'name': 'messages/${_journal.length}'};
      }
    } else if (r.method == 'POST' && path == '/v1/sms') {
      if ((r.headers.value('x-api-key') ?? '').isEmpty) {
        status = 401;
        note('refused', null, 'an SMS without the key');
      } else {
        final Map<String, Object?> m = jsonDecode(body) as Map<String, Object?>;
        note('sms', m['phone'], m);
        status = 201;
        answer = <String, Object?>{
          'id': 'sms-${_journal.length}',
          'status': 'queued',
        };
      }
    } else {
      status = 404;
      note('refused', null, '${r.method} $path');
    }
  } on Object catch (e) {
    status = 400;
    note('refused', null, '$e');
  }
  r.response
    ..statusCode = status
    ..headers.contentType = ContentType.json
    ..write(jsonEncode(answer ?? <String, Object?>{}));
  await r.response.close();
}
