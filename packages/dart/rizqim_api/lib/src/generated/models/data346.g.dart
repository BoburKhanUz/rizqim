// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data346.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data346 _$Data346FromJson(Map<String, dynamic> json) => Data346(
  session: json['session'] == null
      ? null
      : Session4.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data346ToJson(Data346 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
