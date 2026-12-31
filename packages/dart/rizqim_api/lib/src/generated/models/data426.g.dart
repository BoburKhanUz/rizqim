// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data426.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data426 _$Data426FromJson(Map<String, dynamic> json) => Data426(
  session: json['session'] == null
      ? null
      : Session2.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data426ToJson(Data426 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
