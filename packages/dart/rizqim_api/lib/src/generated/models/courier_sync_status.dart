// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 7 (7.2): the answer to one op of POST /courier/sync. courier_ops.status holds the first three; a `retry` is never stored.
/// | |.
/// |---|.
/// | `applied` <br/>  |.
/// | `duplicate` <br/> Already done (by this op_id or by another client): reads as done |.
/// | `rejected` <br/> Final for this op_id |.
/// | `retry` <br/> A passing failure (a lock wait): send the same op_id again |.
@JsonEnum()
enum CourierSyncStatus {
  @JsonValue('applied')
  applied('applied'),
  @JsonValue('duplicate')
  duplicate('duplicate'),
  @JsonValue('rejected')
  rejected('rejected'),
  @JsonValue('retry')
  retry('retry'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const CourierSyncStatus(this.json);

  factory CourierSyncStatus.fromJson(String json) =>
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
  static List<CourierSyncStatus> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
