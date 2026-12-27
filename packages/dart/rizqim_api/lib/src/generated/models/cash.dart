// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'cash.g.dart';

@JsonSerializable()
class Cash {
  const Cash({required this.balance, required this.held, required this.limit});

  factory Cash.fromJson(Map<String, Object?> json) => _$CashFromJson(json);

  final String balance;
  final String held;
  final String limit;

  Map<String, Object?> toJson() => _$CashToJson(this);
}
