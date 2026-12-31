// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'sync_key.dart';
import 'device10.dart';
import 'store2.dart';
import 'branch3.dart';

part 'data32.g.dart';

@JsonSerializable()
class Data32 {
  const Data32({
    required this.token,
    required this.syncKey,
    required this.device,
    required this.store,
    required this.branch,
  });

  factory Data32.fromJson(Map<String, Object?> json) => _$Data32FromJson(json);

  final String token;
  @JsonKey(name: 'sync_key')
  final SyncKey? syncKey;
  final Device10 device;
  final Store2? store;
  final Branch3? branch;

  Map<String, Object?> toJson() => _$Data32ToJson(this);
}
