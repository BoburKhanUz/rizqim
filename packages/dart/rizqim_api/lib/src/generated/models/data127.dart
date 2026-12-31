// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'branch_status.dart';
import 'pause6.dart';

part 'data127.g.dart';

@JsonSerializable()
class Data127 {
  const Data127({
    required this.branchId,
    required this.status,
    required this.isOpenNow,
    required this.pause,
    required this.serverTime,
  });

  factory Data127.fromJson(Map<String, Object?> json) =>
      _$Data127FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final BranchStatus status;
  @JsonKey(name: 'is_open_now')
  final bool isOpenNow;
  final Pause6? pause;
  @JsonKey(name: 'server_time')
  final String serverTime;

  Map<String, Object?> toJson() => _$Data127ToJson(this);
}
