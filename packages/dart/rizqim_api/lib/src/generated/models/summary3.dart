// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'now.dart';
import 'if_value.dart';

part 'summary3.g.dart';

@JsonSerializable()
class Summary3 {
  const Summary3({
    required this.now,
    required this.ifValue,
    required this.affected,
  });

  factory Summary3.fromJson(Map<String, Object?> json) =>
      _$Summary3FromJson(json);

  final Now now;

  /// The name has been replaced because it contains a keyword. Original name: `if`.
  @JsonKey(name: 'if')
  final IfValue ifValue;
  final int affected;

  Map<String, Object?> toJson() => _$Summary3ToJson(this);
}
