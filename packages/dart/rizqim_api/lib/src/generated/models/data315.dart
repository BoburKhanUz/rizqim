// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'period5.dart';
import 'summary5.dart';
import 'by_reason.dart';
import 'by_actor.dart';
import 'unpaid_expired.dart';
import 'refunds.dart';

part 'data315.g.dart';

@JsonSerializable()
class Data315 {
  const Data315({
    required this.period,
    required this.branchId,
    required this.summary,
    required this.byReason,
    required this.byActor,
    required this.unpaidExpired,
    required this.refunds,
  });

  factory Data315.fromJson(Map<String, Object?> json) =>
      _$Data315FromJson(json);

  final Period5 period;
  @JsonKey(name: 'branch_id')
  final int? branchId;
  final Summary5 summary;
  @JsonKey(name: 'by_reason')
  final List<ByReason> byReason;
  @JsonKey(name: 'by_actor')
  final List<ByActor> byActor;
  @JsonKey(name: 'unpaid_expired')
  final UnpaidExpired unpaidExpired;
  final Refunds refunds;

  Map<String, Object?> toJson() => _$Data315ToJson(this);
}
