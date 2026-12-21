// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data302.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data302 _$Data302FromJson(Map<String, dynamic> json) => Data302(
  session: json['session'] == null
      ? null
      : Session2.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data302ToJson(Data302 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
