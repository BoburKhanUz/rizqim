// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// How the money of a cancelled order goes back to the customer (App\Services\Payment\RefundPlan), the one that asks least of the store first.
/// | |.
/// |---|.
/// | `none` <br/> Nothing was paid, or nothing of it is left. |.
/// | `balance` <br/> Keshbek: back on the customer's balance at once. |.
/// | `provider_auto` <br/> The provider gives it back by itself (Paylov's payment/cancel). |.
/// | `manual` <br/> Somebody has to give it back by hand. |.
/// | `store_own` <br/> By hand too, and from the store's own provider account: RIZQIM holds none of it (StoreOwnRefund). |.
@JsonEnum()
enum RefundRoute {
  @JsonValue('none')
  none('none'),
  @JsonValue('balance')
  balance('balance'),
  @JsonValue('provider_auto')
  providerAuto('provider_auto'),
  @JsonValue('manual')
  manual('manual'),
  @JsonValue('store_own')
  storeOwn('store_own'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const RefundRoute(this.json);

  factory RefundRoute.fromJson(String json) =>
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
  static List<RefundRoute> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
