// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data384.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data384 _$Data384FromJson(Map<String, dynamic> json) => Data384(
  session: json['session'] == null
      ? null
      : Session4.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data384ToJson(Data384 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
