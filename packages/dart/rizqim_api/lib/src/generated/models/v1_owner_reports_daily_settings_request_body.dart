// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'send_time.dart';
import 'recipients.dart';

part 'v1_owner_reports_daily_settings_request_body.g.dart';

@JsonSerializable()
class V1OwnerReportsDailySettingsRequestBody {
  const V1OwnerReportsDailySettingsRequestBody({
    required this.enabled,
    required this.sendTime,
    required this.recipients,
    this.branchIds,
    this.perBranch,
    this.includeProfit,
    this.includeLowStock,
  });

  factory V1OwnerReportsDailySettingsRequestBody.fromJson(
    Map<String, Object?> json,
  ) => _$V1OwnerReportsDailySettingsRequestBodyFromJson(json);

  final bool enabled;
  @JsonKey(name: 'send_time')
  final SendTime sendTime;
  final Recipients recipients;
  @JsonKey(name: 'branch_ids')
  final List<int>? branchIds;
  @JsonKey(name: 'per_branch')
  final bool? perBranch;
  @JsonKey(name: 'include_profit')
  final bool? includeProfit;
  @JsonKey(name: 'include_low_stock')
  final bool? includeLowStock;

  Map<String, Object?> toJson() =>
      _$V1OwnerReportsDailySettingsRequestBodyToJson(this);
}
