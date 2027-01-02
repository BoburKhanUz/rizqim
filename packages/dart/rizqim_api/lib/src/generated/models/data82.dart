// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'days2.dart';

part 'data82.g.dart';

@JsonSerializable()
class Data82 {
  const Data82({
    required this.total,
    required this.paid,
    required this.unpaid,
    required this.deliveries,
    required this.cashCollected,
    required this.days,
  });

  factory Data82.fromJson(Map<String, Object?> json) => _$Data82FromJson(json);

  final String total;
  final String paid;
  final String unpaid;
  final int deliveries;
  @JsonKey(name: 'cash_collected')
  final String cashCollected;
  final List<Days2> days;

  Map<String, Object?> toJson() => _$Data82ToJson(this);
}
