// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'period6.dart';
import 'ratings.dart';

part 'data197.g.dart';

@JsonSerializable()
class Data197 {
  const Data197({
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
  });

  factory Data197.fromJson(Map<String, Object?> json) =>
      _$Data197FromJson(json);

  final Period6 period;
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

  Map<String, Object?> toJson() => _$Data197ToJson(this);
}
