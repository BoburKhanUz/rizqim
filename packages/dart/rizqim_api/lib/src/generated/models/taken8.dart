// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'taken8.g.dart';

@JsonSerializable()
class Taken8 {
  const Taken8({required this.count, required this.amount, required this.cash});

  factory Taken8.fromJson(Map<String, Object?> json) => _$Taken8FromJson(json);

  final int count;
  final String amount;
  final String cash;

  Map<String, Object?> toJson() => _$Taken8ToJson(this);
}
