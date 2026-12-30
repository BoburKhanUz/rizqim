// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'refunds16.g.dart';

@JsonSerializable()
class Refunds16 {
  const Refunds16({required this.count, required this.amount});

  factory Refunds16.fromJson(Map<String, Object?> json) =>
      _$Refunds16FromJson(json);

  final int count;
  final String amount;

  Map<String, Object?> toJson() => _$Refunds16ToJson(this);
}
