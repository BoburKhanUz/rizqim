// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'voids6.g.dart';

@JsonSerializable()
class Voids6 {
  const Voids6({required this.count, required this.amount});

  factory Voids6.fromJson(Map<String, Object?> json) => _$Voids6FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$Voids6ToJson(this);
}
