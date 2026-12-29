// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'days.dart';

part 'data20.g.dart';

@JsonSerializable()
class Data20 {
  const Data20({
    required this.total,
    required this.deliveries,
    required this.cashCollected,
    required this.days,
  });

  factory Data20.fromJson(Map<String, Object?> json) => _$Data20FromJson(json);

  final String total;
  final int deliveries;
  @JsonKey(name: 'cash_collected')
  final String cashCollected;
  final List<Days> days;

  Map<String, Object?> toJson() => _$Data20ToJson(this);
}
