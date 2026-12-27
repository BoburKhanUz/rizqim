// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'sync_key.dart';
import 'device10.dart';
import 'store.dart';
import 'branch2.dart';

part 'data21.g.dart';

@JsonSerializable()
class Data21 {
  const Data21({
    required this.token,
    required this.syncKey,
    required this.device,
    required this.store,
    required this.branch,
  });

  factory Data21.fromJson(Map<String, Object?> json) => _$Data21FromJson(json);

  final String token;
  @JsonKey(name: 'sync_key')
  final SyncKey? syncKey;
  final Device10 device;
  final Store? store;
  final Branch2? branch;

  Map<String, Object?> toJson() => _$Data21ToJson(this);
}
