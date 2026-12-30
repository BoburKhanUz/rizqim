// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

/// fiscal_settings.sandbox.lose_answer: how the sandbox provider loses an answer. Our side sees the same silence; only its status() tells the two apart.
/// | |.
/// |---|.
/// | `registered` <br/> It took the receipt, and the answer never came back |.
/// | `not_registered` <br/> The receipt never reached it |.
@JsonEnum()
enum SandboxLostAnswer {
  @JsonValue('registered')
  registered('registered'),
  @JsonValue('not_registered')
  notRegistered('not_registered'),

  /// Default value for all unparsed values, allows backward compatibility when adding new values on the backend.
  $unknown(null);

  const SandboxLostAnswer(this.json);

  factory SandboxLostAnswer.fromJson(String json) =>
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
  static List<SandboxLostAnswer> get $valuesDefined =>
      values.where((value) => value != $unknown).toList();
}
