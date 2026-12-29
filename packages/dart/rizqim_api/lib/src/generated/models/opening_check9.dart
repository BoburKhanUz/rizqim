// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'opening_check9.g.dart';

@JsonSerializable()
class OpeningCheck9 {
  const OpeningCheck9({
    required this.previousClose,
    required this.difference,
    required this.reason,
    required this.note,
  });

  factory OpeningCheck9.fromJson(Map<String, Object?> json) =>
      _$OpeningCheck9FromJson(json);

  @JsonKey(name: 'previous_close')
  final String previousClose;
  final String difference;
  final String? reason;
  final String? note;

  Map<String, Object?> toJson() => _$OpeningCheck9ToJson(this);
}
