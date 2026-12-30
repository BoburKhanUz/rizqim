// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'device21.dart';
import 'opened_by7.dart';
import 'closed_by11.dart';
import 'opening_check11.dart';
import 'summary18.dart';
import 'bank_terminal2.dart';

part 'data502.g.dart';

@JsonSerializable()
class Data502 {
  const Data502({
    required this.uuid,
    required this.status,
    required this.branchId,
    required this.device,
    required this.businessDate,
    required this.openedAt,
    required this.openedBy,
    required this.openingCash,
    required this.closedAt,
    required this.closedBy,
    required this.expectedCash,
    required this.countedCash,
    required this.countedBreakdown,
    required this.difference,
    required this.zNumber,
    required this.forceClosed,
    required this.closeNote,
    required this.openingCheck,
    required this.summary,
    required this.bankTerminal,
  });

  factory Data502.fromJson(Map<String, Object?> json) =>
      _$Data502FromJson(json);

  final String uuid;
  final String status;
  @JsonKey(name: 'branch_id')
  final int branchId;
  final Device21? device;
  @JsonKey(name: 'business_date')
  final String businessDate;
  @JsonKey(name: 'opened_at')
  final String openedAt;
  @JsonKey(name: 'opened_by')
  final OpenedBy7? openedBy;
  @JsonKey(name: 'opening_cash')
  final String openingCash;
  @JsonKey(name: 'closed_at')
  final String? closedAt;
  @JsonKey(name: 'closed_by')
  final ClosedBy11? closedBy;
  @JsonKey(name: 'expected_cash')
  final String? expectedCash;
  @JsonKey(name: 'counted_cash')
  final String? countedCash;
  @JsonKey(name: 'counted_breakdown')
  final Map<String, int>? countedBreakdown;
  final String? difference;
  @JsonKey(name: 'z_number')
  final int? zNumber;
  @JsonKey(name: 'force_closed')
  final bool forceClosed;
  @JsonKey(name: 'close_note')
  final String? closeNote;
  @JsonKey(name: 'opening_check')
  final OpeningCheck11? openingCheck;
  final Summary18? summary;
  @JsonKey(name: 'bank_terminal')
  final BankTerminal2? bankTerminal;

  Map<String, Object?> toJson() => _$Data502ToJson(this);
}
