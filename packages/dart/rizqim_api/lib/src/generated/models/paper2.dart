// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'paper2.g.dart';

@JsonSerializable()
class Paper2 {
  const Paper2({
    required this.number,
    required this.date,
    required this.supplier,
    required this.total,
  });

  factory Paper2.fromJson(Map<String, Object?> json) => _$Paper2FromJson(json);

  final String? number;
  final String? date;
  final String? supplier;
  final String? total;

  Map<String, Object?> toJson() => _$Paper2ToJson(this);
}
