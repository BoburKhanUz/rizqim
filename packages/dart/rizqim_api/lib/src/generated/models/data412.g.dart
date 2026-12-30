// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data412.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data412 _$Data412FromJson(Map<String, dynamic> json) => Data412(
  session: json['session'] == null
      ? null
      : Session2.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data412ToJson(Data412 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
