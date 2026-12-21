// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'period6.dart';
import 'summary4.dart';
import 'series2.dart';
import 'by_channel2.dart';
import 'by_branch.dart';
import 'by_payment_method2.dart';
import 'by_order_type2.dart';
import 'weekdays.dart';
import 'heatmap.dart';
import 'hours3.dart';
import 'delta3.dart';

part 'data197.g.dart';

@JsonSerializable()
class Data197 {
  const Data197({
    required this.period,
    required this.branchId,
    required this.summary,
    required this.byStatus,
    required this.series,
    required this.byChannel,
    required this.byBranch,
    required this.byPaymentMethod,
    required this.byOrderType,
    this.weekdays,
    this.heatmap,
    this.hours,
    this.compare,
    this.previous,
    this.delta,
  });

  factory Data197.fromJson(Map<String, Object?> json) =>
      _$Data197FromJson(json);

  final Period6 period;
  @JsonKey(name: 'branch_id')
  final int? branchId;
  final Summary4 summary;
  @JsonKey(name: 'by_status')
  final Map<String, int> byStatus;
  final List<Series2> series;
  @JsonKey(name: 'by_channel')
  final List<ByChannel2> byChannel;
  @JsonKey(name: 'by_branch')
  final List<ByBranch> byBranch;
  @JsonKey(name: 'by_payment_method')
  final List<ByPaymentMethod2> byPaymentMethod;
  @JsonKey(name: 'by_order_type')
  final List<ByOrderType2> byOrderType;
  final List<Weekdays>? weekdays;
  final Heatmap? heatmap;
  final Hours3? hours;
  final String? compare;
  final Map<String, dynamic>? previous;
  final Delta3? delta;

  Map<String, Object?> toJson() => _$Data197ToJson(this);
}
