// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Wave M5 S5-a: what GET /terminal `app_release.state` says. Only a notice, never a gate: no state stops a shift, an order, a payment, a receipt, a refund or the offline sync.
/// | |.
/// |---|.
/// | `ok` <br/> Nothing to say: the latest version, or the till never reported one. |.
/// | `update_available` <br/> A newer version exists (a quiet notice), or the till is below the minimum but before `minimum_from`. |.
/// | `update_required` <br/> Below the minimum and past `minimum_from` (a red notice; the till still works). |.
@JsonEnum()
enum AppReleaseState {
  @JsonValue('ok')
  ok('ok'),
  @JsonValue('update_available')
  updateAvailable('update_available'),
  @JsonValue('update_required')
  updateRequired('update_required'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const AppReleaseState(this.json);

  factory AppReleaseState.fromJson(String json) =>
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
  static List<AppReleaseState> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
