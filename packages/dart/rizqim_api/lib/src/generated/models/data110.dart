// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'data110.g.dart';

@JsonSerializable()
class Data110 {
  const Data110({
    required this.staff,
    required this.devices,
    required this.zones,
    required this.openOrders,
  });

  factory Data110.fromJson(Map<String, Object?> json) =>
      _$Data110FromJson(json);

  final int staff;
  final int devices;
  final int zones;
  @JsonKey(name: 'open_orders')
  final int openOrders;

  Map<String, Object?> toJson() => _$Data110ToJson(this);
}
