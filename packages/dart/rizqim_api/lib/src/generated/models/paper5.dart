// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'paper5.g.dart';

@JsonSerializable()
class Paper5 {
  const Paper5({
    required this.number,
    required this.date,
    required this.supplier,
    required this.total,
  });

  factory Paper5.fromJson(Map<String, Object?> json) => _$Paper5FromJson(json);

  final String? number;
  final String? date;
  final String? supplier;
  final String? total;

  Map<String, Object?> toJson() => _$Paper5ToJson(this);
}
