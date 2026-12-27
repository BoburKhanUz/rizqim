// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data387.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data387 _$Data387FromJson(Map<String, dynamic> json) => Data387(
  session: json['session'] == null
      ? null
      : Session4.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data387ToJson(Data387 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
