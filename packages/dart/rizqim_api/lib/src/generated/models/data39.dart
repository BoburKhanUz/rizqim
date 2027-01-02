// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'days.dart';

part 'data39.g.dart';

@JsonSerializable()
class Data39 {
  const Data39({
    required this.total,
    required this.deliveries,
    required this.cashCollected,
    required this.days,
  });

  factory Data39.fromJson(Map<String, Object?> json) => _$Data39FromJson(json);

  final String total;
  final int deliveries;
  @JsonKey(name: 'cash_collected')
  final String cashCollected;
  final List<Days> days;

  Map<String, Object?> toJson() => _$Data39ToJson(this);
}
