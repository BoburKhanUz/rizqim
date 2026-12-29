// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'by_category.dart';
import 'drawer.dart';

part 'cash2.g.dart';

@JsonSerializable()
class Cash2 {
  const Cash2({
    required this.purchases,
    required this.cashOut,
    required this.wages,
    required this.total,
    required this.byCategory,
    required this.tills,
    required this.drawer,
  });

  factory Cash2.fromJson(Map<String, Object?> json) => _$Cash2FromJson(json);

  final String purchases;
  @JsonKey(name: 'cash_out')
  final String cashOut;
  final String wages;
  final String total;
  @JsonKey(name: 'by_category')
  final List<ByCategory> byCategory;
  final int tills;
  final Drawer drawer;

  Map<String, Object?> toJson() => _$Cash2ToJson(this);
}
