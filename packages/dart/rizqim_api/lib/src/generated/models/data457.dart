// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'branch20.dart';
import 'store9.dart';
import 'device14.dart';
import 'modules2.dart';
import 'cart.dart';

part 'data457.g.dart';

@JsonSerializable()
class Data457 {
  const Data457({
    required this.branch,
    required this.store,
    required this.device,
    required this.tillUuid,
    required this.modules,
    required this.serverTime,
    required this.cart,
  });

  factory Data457.fromJson(Map<String, Object?> json) =>
      _$Data457FromJson(json);

  final Branch20 branch;
  final Store9? store;
  final Device14 device;
  @JsonKey(name: 'till_uuid')
  final String? tillUuid;
  final Modules2 modules;
  @JsonKey(name: 'server_time')
  final String serverTime;
  final Cart? cart;

  Map<String, Object?> toJson() => _$Data457ToJson(this);
}
