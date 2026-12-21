// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'branch19.dart';
import 'store5.dart';
import 'device12.dart';
import 'modules2.dart';
import 'cart.dart';

part 'data310.g.dart';

@JsonSerializable()
class Data310 {
  const Data310({
    required this.branch,
    required this.store,
    required this.device,
    required this.tillUuid,
    required this.modules,
    required this.serverTime,
    required this.cart,
  });

  factory Data310.fromJson(Map<String, Object?> json) =>
      _$Data310FromJson(json);

  final Branch19 branch;
  final Store5? store;
  final Device12 device;
  @JsonKey(name: 'till_uuid')
  final String? tillUuid;
  final Modules2 modules;
  @JsonKey(name: 'server_time')
  final String serverTime;
  final Cart? cart;

  Map<String, Object?> toJson() => _$Data310ToJson(this);
}
