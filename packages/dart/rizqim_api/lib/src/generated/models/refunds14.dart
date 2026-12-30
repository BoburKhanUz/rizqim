// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'refunds14.g.dart';

@JsonSerializable()
class Refunds14 {
  const Refunds14({required this.count, required this.amount});

  factory Refunds14.fromJson(Map<String, Object?> json) =>
      _$Refunds14FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$Refunds14ToJson(this);
}
