// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'period11.dart';
import 'ratings.dart';
import 'closed_minutes_by.dart';

part 'data227.g.dart';

@JsonSerializable()
class Data227 {
  const Data227({
    required this.period,
    required this.branchId,
    required this.channels,
    required this.orders,
    required this.accepted,
    required this.acceptanceRate,
    required this.canceled,
    required this.cancelRate,
    required this.avgAcceptSeconds,
    required this.avgPrepSeconds,
    required this.ratings,
    required this.closedMinutes,
    required this.closedMinutesFrom,
    required this.closedMinutesBy,
  });

  factory Data227.fromJson(Map<String, Object?> json) =>
      _$Data227FromJson(json);

  final Period11 period;
  @JsonKey(name: 'branch_id')
  final int? branchId;
  final List<String> channels;
  final int orders;
  final int accepted;
  @JsonKey(name: 'acceptance_rate')
  final String? acceptanceRate;
  final int canceled;
  @JsonKey(name: 'cancel_rate')
  final String? cancelRate;
  @JsonKey(name: 'avg_accept_seconds')
  final int? avgAcceptSeconds;
  @JsonKey(name: 'avg_prep_seconds')
  final int? avgPrepSeconds;
  final Ratings ratings;
  @JsonKey(name: 'closed_minutes')
  final int? closedMinutes;
  @JsonKey(name: 'closed_minutes_from')
  final String? closedMinutesFrom;
  @JsonKey(name: 'closed_minutes_by')
  final ClosedMinutesBy? closedMinutesBy;

  Map<String, Object?> toJson() => _$Data227ToJson(this);
}
