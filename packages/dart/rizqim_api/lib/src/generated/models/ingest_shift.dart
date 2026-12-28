// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// Phase 7, K3: `shift` of the answer of POST /courier/locations.
/// | |.
/// |---|.
/// | `open` <br/>  |.
/// | `ended` <br/> The shift is over: the phone stops, as after a 401 `ingest_invalid` (which is what it nearly always meets) |.
@JsonEnum()
enum IngestShift {
  @JsonValue('open')
  open('open'),
  @JsonValue('ended')
  ended('ended'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const IngestShift(this.json);

  factory IngestShift.fromJson(String json) =>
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
  static List<IngestShift> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
