// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'paper6.g.dart';

@JsonSerializable()
class Paper6 {
  const Paper6({
    required this.number,
    required this.date,
    required this.supplier,
    required this.total,
  });

  factory Paper6.fromJson(Map<String, Object?> json) => _$Paper6FromJson(json);

  final String? number;
  final String? date;
  final String? supplier;
  final String? total;

  Map<String, Object?> toJson() => _$Paper6ToJson(this);
}
