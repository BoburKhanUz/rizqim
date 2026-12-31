// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'paper3.g.dart';

@JsonSerializable()
class Paper3 {
  const Paper3({
    required this.number,
    required this.date,
    required this.supplier,
    required this.total,
  });

  factory Paper3.fromJson(Map<String, Object?> json) => _$Paper3FromJson(json);

  final String? number;
  final String? date;
  final String? supplier;
  final String? total;

  Map<String, Object?> toJson() => _$Paper3ToJson(this);
}
