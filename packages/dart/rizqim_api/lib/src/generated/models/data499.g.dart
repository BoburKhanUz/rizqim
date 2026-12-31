// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data499.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data499 _$Data499FromJson(Map<String, dynamic> json) => Data499(
  slots: (json['slots'] as List<dynamic>)
      .map((e) => Slots10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data499ToJson(Data499 instance) => <String, dynamic>{
  'slots': instance.slots,
};
