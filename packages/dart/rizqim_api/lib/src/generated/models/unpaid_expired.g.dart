// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'unpaid_expired.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

UnpaidExpired _$UnpaidExpiredFromJson(Map<String, dynamic> json) =>
    UnpaidExpired(
      count: (json['count'] as num).toInt(),
      lostRevenue: json['lost_revenue'] as String,
    );

Map<String, dynamic> _$UnpaidExpiredToJson(UnpaidExpired instance) =>
    <String, dynamic>{
      'count': instance.count,
      'lost_revenue': instance.lostRevenue,
    };
