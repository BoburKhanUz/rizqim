// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data497.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data497 _$Data497FromJson(Map<String, dynamic> json) => Data497(
  slots: (json['slots'] as List<dynamic>)
      .map((e) => Slots10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data497ToJson(Data497 instance) => <String, dynamic>{
  'slots': instance.slots,
};
