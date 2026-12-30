// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'corrections19.g.dart';

@JsonSerializable()
class Corrections19 {
  const Corrections19({required this.count, required this.amount});

  factory Corrections19.fromJson(Map<String, Object?> json) =>
      _$Corrections19FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$Corrections19ToJson(this);
}
