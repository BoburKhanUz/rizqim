// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data434.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data434 _$Data434FromJson(Map<String, dynamic> json) => Data434(
  session: json['session'] == null
      ? null
      : Session3.fromJson(json['session'] as Map<String, dynamic>),
  todayMinutes: (json['today_minutes'] as num).toInt(),
  businessDate: json['business_date'] as String,
);

Map<String, dynamic> _$Data434ToJson(Data434 instance) => <String, dynamic>{
  'session': instance.session,
  'today_minutes': instance.todayMinutes,
  'business_date': instance.businessDate,
};
