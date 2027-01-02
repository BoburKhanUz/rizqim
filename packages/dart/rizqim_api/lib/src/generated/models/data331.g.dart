// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data331.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data331 _$Data331FromJson(Map<String, dynamic> json) => Data331(
  calendar: Calendar.fromJson(json['calendar'] as Map<String, dynamic>),
  tariffs: (json['tariffs'] as List<dynamic>)
      .map((e) => Tariffs.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data331ToJson(Data331 instance) => <String, dynamic>{
  'calendar': instance.calendar,
  'tariffs': instance.tariffs,
};
