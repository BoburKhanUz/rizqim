// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'opening_check2.g.dart';

@JsonSerializable()
class OpeningCheck2 {
  const OpeningCheck2({
    required this.previousClose,
    required this.difference,
    required this.reason,
    required this.note,
  });

  factory OpeningCheck2.fromJson(Map<String, Object?> json) =>
      _$OpeningCheck2FromJson(json);

  @JsonKey(name: 'previous_close')
  final String previousClose;
  final String difference;
  final String? reason;
  final String? note;

  Map<String, Object?> toJson() => _$OpeningCheck2ToJson(this);
}
