// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'average_check.g.dart';

@JsonSerializable()
class AverageCheck {
  const AverageCheck({required this.absolute, required this.percent});

  factory AverageCheck.fromJson(Map<String, Object?> json) =>
      _$AverageCheckFromJson(json);

  final String absolute;
  final int? percent;

  Map<String, Object?> toJson() => _$AverageCheckToJson(this);
}
