// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data395.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data395 _$Data395FromJson(Map<String, dynamic> json) => Data395(
  session: json['session'] == null
      ? null
      : Session3.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data395ToJson(Data395 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
