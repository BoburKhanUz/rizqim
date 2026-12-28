// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 7, K3 (docs/PHASE7_PLAN.md 7.3): `state` of GET /orders/{uuid}/tracking, what the customer is told about their courier. `position` is there for DELIVERING and ARRIVED only.
/// | |.
/// |---|.
/// | `unavailable` <br/> Nothing to follow: no delivery of the courier app (its flag off, a pickup order, a courier who is not tracked) |.
/// | `waiting` <br/> Nobody has the food on the road: not picked up, being handed to another courier, or failed at the door and the store decides. It may leave (again): go on asking |.
/// | `delivering` <br/> On the way to this customer next |.
/// | `delivering_other` <br/> On the way, but to somebody else first: where the courier is would show another customer's address |.
/// | `no_signal` <br/> On the way to this customer, and the phone has said nothing for `courier.gps.tracking.visible_s` |.
/// | `arrived` <br/> At the door |.
/// | `finished` <br/> The order is delivered or cancelled: nobody to follow any more. Stop asking |.
@JsonEnum()
enum TrackingState {
  @JsonValue('unavailable')
  unavailable('unavailable'),
  @JsonValue('waiting')
  waiting('waiting'),
  @JsonValue('delivering')
  delivering('delivering'),
  @JsonValue('delivering_other')
  deliveringOther('delivering_other'),
  @JsonValue('no_signal')
  noSignal('no_signal'),
  @JsonValue('arrived')
  arrived('arrived'),
  @JsonValue('finished')
  finished('finished'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const TrackingState(this.json);

  factory TrackingState.fromJson(String json) =>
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
  static List<TrackingState> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
