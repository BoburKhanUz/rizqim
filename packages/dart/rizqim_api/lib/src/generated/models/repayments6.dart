// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'repayments6.g.dart';

@JsonSerializable()
class Repayments6 {
  const Repayments6({
    required this.count,
    required this.amount,
    required this.cash,
  });

  factory Repayments6.fromJson(Map<String, Object?> json) =>
      _$Repayments6FromJson(json);

  final int count;
  final String amount;
  final String cash;

  Map<String, Object?> toJson() => _$Repayments6ToJson(this);
}
