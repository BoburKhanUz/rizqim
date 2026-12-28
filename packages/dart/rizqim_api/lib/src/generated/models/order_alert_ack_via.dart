// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 8 (4.3): order_alerts.ack_via, where the answer came from, read from the request itself (guard, device type, route name) by the listener that closes the alert.
/// | |.
/// |---|.
/// | `partner_app` <br/>  |.
/// | `pos` <br/> A till, a waiter's phone or a kitchen display |.
/// | `web` <br/>  |.
/// | `miniapp` <br/>  |.
/// | `telegram` <br/>  |.
/// | `system` <br/>  |.
/// | `unknown` <br/> The request could not be told: written rather than guessed |.
@JsonEnum()
enum OrderAlertAckVia {
  @JsonValue('partner_app')
  partnerApp('partner_app'),
  @JsonValue('pos')
  pos('pos'),
  @JsonValue('web')
  web('web'),
  @JsonValue('miniapp')
  miniapp('miniapp'),
  @JsonValue('telegram')
  telegram('telegram'),
  @JsonValue('system')
  system('system'),
  @JsonValue('unknown')
  unknown('unknown'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const OrderAlertAckVia(this.json);

  factory OrderAlertAckVia.fromJson(String json) =>
      values.firstWhere((e) => e.json == json, orElse: () => $unknown);

  final String? json;
  String toJson() {
    final value = json;
    if (value == null) {
      throw StateError(
        'Cannot convert enum value with null JSON representation to String. '
        'This usually happens for \$unknown or @JsonValue(null) entries.',
      );
    }
    return value as String;
  }

  @override
  String toString() => json?.toString() ?? super.toString();

  /// Returns all defined enum values excluding the $unknown value.
  static List<OrderAlertAckVia> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
