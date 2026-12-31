// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'courier_pay_mode.dart';
import 'couriers.dart';

part 'data53.g.dart';

@JsonSerializable()
class Data53 {
  const Data53({
    required this.from,
    required this.to,
    required this.payMode,
    required this.couriers,
  });

  factory Data53.fromJson(Map<String, Object?> json) => _$Data53FromJson(json);

  final String from;
  final String to;
  @JsonKey(name: 'pay_mode')
  final CourierPayMode payMode;
  final List<Couriers> couriers;

  Map<String, Object?> toJson() => _$Data53ToJson(this);
}
