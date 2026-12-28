// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data465.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data465 _$Data465FromJson(Map<String, dynamic> json) => Data465(
  slots: (json['slots'] as List<dynamic>)
      .map((e) => Slots10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data465ToJson(Data465 instance) => <String, dynamic>{
  'slots': instance.slots,
};
