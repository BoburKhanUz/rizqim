// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'last_run2.dart';

part 'data219.g.dart';

@JsonSerializable()
class Data219 {
  const Data219({
    required this.enabled,
    required this.sendTime,
    required this.recipients,
    required this.branchIds,
    required this.perBranch,
    required this.includeProfit,
    required this.includeLowStock,
    required this.timezone,
    required this.nextDueAt,
    required this.sendTimes,
    required this.storeChatLinked,
    required this.ownersWithTelegram,
    required this.paused,
    required this.lastError,
    required this.lastRun,
  });

  factory Data219.fromJson(Map<String, Object?> json) =>
      _$Data219FromJson(json);

  final bool enabled;
  @JsonKey(name: 'send_time')
  final String sendTime;
  final String recipients;
  @JsonKey(name: 'branch_ids')
  final List<int>? branchIds;
  @JsonKey(name: 'per_branch')
  final bool perBranch;
  @JsonKey(name: 'include_profit')
  final bool includeProfit;
  @JsonKey(name: 'include_low_stock')
  final bool includeLowStock;
  final String timezone;
  @JsonKey(name: 'next_due_at')
  final String? nextDueAt;
  @JsonKey(name: 'send_times')
  final List<String> sendTimes;
  @JsonKey(name: 'store_chat_linked')
  final bool storeChatLinked;
  @JsonKey(name: 'owners_with_telegram')
  final int ownersWithTelegram;
  final String? paused;
  @JsonKey(name: 'last_error')
  final String? lastError;
  @JsonKey(name: 'last_run')
  final LastRun2? lastRun;

  Map<String, Object?> toJson() => _$Data219ToJson(this);
}
