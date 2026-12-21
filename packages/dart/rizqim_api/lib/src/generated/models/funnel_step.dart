// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// T4 step 16 (docs/ANALYTICS_PLAN.md 4.1): the steps of the Mini App funnel, in order. A session "did" a step when it has at least one event of it; the last three are read from the order the session's `order_placed` event names.
///
@JsonEnum()
enum FunnelStep {
  @JsonValue('app_open')
  appOpen('app_open'),
  @JsonValue('store_view')
  storeView('store_view'),
  @JsonValue('add_to_cart')
  addToCart('add_to_cart'),
  @JsonValue('checkout_start')
  checkoutStart('checkout_start'),
  @JsonValue('order_placed')
  orderPlaced('order_placed'),
  @JsonValue('confirmed')
  confirmed('confirmed'),
  @JsonValue('delivered')
  delivered('delivered'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const FunnelStep(this.json);

  factory FunnelStep.fromJson(String json) =>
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
  static List<FunnelStep> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
