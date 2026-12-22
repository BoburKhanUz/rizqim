// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data209.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data209 _$Data209FromJson(Map<String, dynamic> json) => Data209(
  period: Period10.fromJson(json['period'] as Map<String, dynamic>),
  branchId: (json['branch_id'] as num?)?.toInt(),
  channels: (json['channels'] as List<dynamic>)
      .map((e) => e as String)
      .toList(),
  orders: (json['orders'] as num).toInt(),
  accepted: (json['accepted'] as num).toInt(),
  acceptanceRate: json['acceptance_rate'] as String?,
  canceled: (json['canceled'] as num).toInt(),
  cancelRate: json['cancel_rate'] as String?,
  avgAcceptSeconds: (json['avg_accept_seconds'] as num?)?.toInt(),
  avgPrepSeconds: (json['avg_prep_seconds'] as num?)?.toInt(),
  ratings: Ratings.fromJson(json['ratings'] as Map<String, dynamic>),
  closedMinutes: (json['closed_minutes'] as num?)?.toInt(),
  closedMinutesFrom: json['closed_minutes_from'] as String?,
  closedMinutesBy: json['closed_minutes_by'] == null
      ? null
      : ClosedMinutesBy.fromJson(
          json['closed_minutes_by'] as Map<String, dynamic>,
        ),
);

Map<String, dynamic> _$Data209ToJson(Data209 instance) => <String, dynamic>{
  'period': instance.period,
  'branch_id': instance.branchId,
  'channels': instance.channels,
  'orders': instance.orders,
  'accepted': instance.accepted,
  'acceptance_rate': instance.acceptanceRate,
  'canceled': instance.canceled,
  'cancel_rate': instance.cancelRate,
  'avg_accept_seconds': instance.avgAcceptSeconds,
  'avg_prep_seconds': instance.avgPrepSeconds,
  'ratings': instance.ratings,
  'closed_minutes': instance.closedMinutes,
  'closed_minutes_from': instance.closedMinutesFrom,
  'closed_minutes_by': instance.closedMinutesBy,
};
