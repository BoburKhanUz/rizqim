// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'branch19.dart';
import 'store4.dart';
import 'device12.dart';
import 'modules2.dart';
import 'cart.dart';

part 'data309.g.dart';

@JsonSerializable()
class Data309 {
  const Data309({
    required this.branch,
    required this.store,
    required this.device,
    required this.tillUuid,
    required this.modules,
    required this.serverTime,
    required this.cart,
  });

  factory Data309.fromJson(Map<String, Object?> json) =>
      _$Data309FromJson(json);

  final Branch19 branch;
  final Store4? store;
  final Device12 device;
  @JsonKey(name: 'till_uuid')
  final String? tillUuid;
  final Modules2 modules;
  @JsonKey(name: 'server_time')
  final String serverTime;
  final Cart? cart;

  Map<String, Object?> toJson() => _$Data309ToJson(this);
}
