// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data109.g.dart';

@JsonSerializable()
class Data109 {
  const Data109({
    required this.staff,
    required this.devices,
    required this.zones,
    required this.openOrders,
  });

  factory Data109.fromJson(Map<String, Object?> json) =>
      _$Data109FromJson(json);

  final int staff;
  final int devices;
  final int zones;
  @JsonKey(name: 'open_orders')
  final int openOrders;

  Map<String, Object?> toJson() => _$Data109ToJson(this);
}
