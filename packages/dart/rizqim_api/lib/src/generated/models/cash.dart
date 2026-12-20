// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'by_category.dart';

part 'cash.g.dart';

@JsonSerializable()
class Cash {
  const Cash({
    required this.purchases,
    required this.cashOut,
    required this.wages,
    required this.total,
    required this.byCategory,
  });

  factory Cash.fromJson(Map<String, Object?> json) => _$CashFromJson(json);

  final String purchases;
  @JsonKey(name: 'cash_out')
  final String cashOut;
  final String wages;
  final String total;
  @JsonKey(name: 'by_category')
  final List<ByCategory> byCategory;

  Map<String, Object?> toJson() => _$CashToJson(this);
}
