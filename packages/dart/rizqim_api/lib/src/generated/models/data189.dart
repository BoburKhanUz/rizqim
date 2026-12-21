// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'period3.dart';
import 'summary2.dart';
import 'by_reason.dart';
import 'by_actor.dart';
import 'unpaid_expired.dart';
import 'refunds.dart';

part 'data189.g.dart';

@JsonSerializable()
class Data189 {
  const Data189({
    required this.period,
    required this.branchId,
    required this.summary,
    required this.byReason,
    required this.byActor,
    required this.unpaidExpired,
    required this.refunds,
  });

  factory Data189.fromJson(Map<String, Object?> json) =>
      _$Data189FromJson(json);

  final Period3 period;
  @JsonKey(name: 'branch_id')
  final int? branchId;
  final Summary2 summary;
  @JsonKey(name: 'by_reason')
  final List<ByReason> byReason;
  @JsonKey(name: 'by_actor')
  final List<ByActor> byActor;
  @JsonKey(name: 'unpaid_expired')
  final UnpaidExpired unpaidExpired;
  final Refunds refunds;

  Map<String, Object?> toJson() => _$Data189ToJson(this);
}
