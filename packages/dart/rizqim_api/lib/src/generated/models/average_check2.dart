// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'average_check2.g.dart';

@JsonSerializable()
class AverageCheck2 {
  const AverageCheck2({required this.absolute, required this.percent});

  factory AverageCheck2.fromJson(Map<String, Object?> json) =>
      _$AverageCheck2FromJson(json);

  final String absolute;
  final int? percent;

  Map<String, Object?> toJson() => _$AverageCheck2ToJson(this);
}
