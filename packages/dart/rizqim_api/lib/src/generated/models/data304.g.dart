// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data304.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data304 _$Data304FromJson(Map<String, dynamic> json) => Data304(
  calendar: Calendar.fromJson(json['calendar'] as Map<String, dynamic>),
  tariffs: (json['tariffs'] as List<dynamic>)
      .map((e) => Tariffs.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data304ToJson(Data304 instance) => <String, dynamic>{
  'calendar': instance.calendar,
  'tariffs': instance.tariffs,
};
