// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'period13.g.dart';

@JsonSerializable()
class Period13 {
  const Period13({
    required this.from,
    required this.to,
    required this.days,
    required this.timezone,
    required this.basis,
  });

  factory Period13.fromJson(Map<String, Object?> json) =>
      _$Period13FromJson(json);

  final String from;
  final String to;
  final int days;
  final String timezone;
  final String basis;

  Map<String, Object?> toJson() => _$Period13ToJson(this);
}
