// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'period2.g.dart';

@JsonSerializable()
class Period2 {
  const Period2({
    required this.from,
    required this.to,
    required this.timezone,
    required this.isOpen,
    required this.generatedAt,
  });

  factory Period2.fromJson(Map<String, Object?> json) =>
      _$Period2FromJson(json);

  final String from;
  final String to;
  final String timezone;
  @JsonKey(name: 'is_open')
  final bool isOpen;
  @JsonKey(name: 'generated_at')
  final String generatedAt;

  Map<String, Object?> toJson() => _$Period2ToJson(this);
}
