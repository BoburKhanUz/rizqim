// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'branch19.dart';
import 'store5.dart';
import 'device14.dart';
import 'modules2.dart';
import 'cart.dart';

part 'data382.g.dart';

@JsonSerializable()
class Data382 {
  const Data382({
    required this.branch,
    required this.store,
    required this.device,
    required this.tillUuid,
    required this.modules,
    required this.serverTime,
    required this.cart,
  });

  factory Data382.fromJson(Map<String, Object?> json) =>
      _$Data382FromJson(json);

  final Branch19 branch;
  final Store5? store;
  final Device14 device;
  @JsonKey(name: 'till_uuid')
  final String? tillUuid;
  final Modules2 modules;
  @JsonKey(name: 'server_time')
  final String serverTime;
  final Cart? cart;

  Map<String, Object?> toJson() => _$Data382ToJson(this);
}
