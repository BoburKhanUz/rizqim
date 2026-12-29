// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'branch20.dart';
import 'store6.dart';
import 'device14.dart';
import 'modules2.dart';
import 'cart.dart';

part 'data419.g.dart';

@JsonSerializable()
class Data419 {
  const Data419({
    required this.branch,
    required this.store,
    required this.device,
    required this.tillUuid,
    required this.modules,
    required this.serverTime,
    required this.cart,
  });

  factory Data419.fromJson(Map<String, Object?> json) =>
      _$Data419FromJson(json);

  final Branch20 branch;
  final Store6? store;
  final Device14 device;
  @JsonKey(name: 'till_uuid')
  final String? tillUuid;
  final Modules2 modules;
  @JsonKey(name: 'server_time')
  final String serverTime;
  final Cart? cart;

  Map<String, Object?> toJson() => _$Data419ToJson(this);
}
