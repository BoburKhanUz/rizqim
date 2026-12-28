// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'branch_status.dart';
import 'pause5.dart';

part 'data110.g.dart';

@JsonSerializable()
class Data110 {
  const Data110({
    required this.branchId,
    required this.status,
    required this.isOpenNow,
    required this.pause,
    required this.serverTime,
  });

  factory Data110.fromJson(Map<String, Object?> json) =>
      _$Data110FromJson(json);

  @JsonKey(name: 'branch_id')
  final int branchId;
  final BranchStatus status;
  @JsonKey(name: 'is_open_now')
  final bool isOpenNow;
  final Pause5? pause;
  @JsonKey(name: 'server_time')
  final String serverTime;

  Map<String, Object?> toJson() => _$Data110ToJson(this);
}
