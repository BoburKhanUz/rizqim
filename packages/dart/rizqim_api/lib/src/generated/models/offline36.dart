// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'offline36.g.dart';

@JsonSerializable()
class Offline36 {
  const Offline36({required this.count, required this.amount});

  factory Offline36.fromJson(Map<String, Object?> json) =>
      _$Offline36FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$Offline36ToJson(this);
}
