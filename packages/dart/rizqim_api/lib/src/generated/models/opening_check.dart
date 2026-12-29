// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'opening_check.g.dart';

@JsonSerializable()
class OpeningCheck {
  const OpeningCheck({
    required this.previousClose,
    required this.difference,
    required this.reason,
    required this.note,
  });

  factory OpeningCheck.fromJson(Map<String, Object?> json) =>
      _$OpeningCheckFromJson(json);

  @JsonKey(name: 'previous_close')
  final String previousClose;
  final String difference;
  final String? reason;
  final String? note;

  Map<String, Object?> toJson() => _$OpeningCheckToJson(this);
}
