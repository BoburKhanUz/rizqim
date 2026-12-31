// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data312.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data312 _$Data312FromJson(Map<String, dynamic> json) => Data312(
  calendar: Calendar.fromJson(json['calendar'] as Map<String, dynamic>),
  tariffs: (json['tariffs'] as List<dynamic>)
      .map((e) => Tariffs.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data312ToJson(Data312 instance) => <String, dynamic>{
  'calendar': instance.calendar,
  'tariffs': instance.tariffs,
};
