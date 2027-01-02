// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data531.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data531 _$Data531FromJson(Map<String, dynamic> json) => Data531(
  slots: (json['slots'] as List<dynamic>)
      .map((e) => Slots10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data531ToJson(Data531 instance) => <String, dynamic>{
  'slots': instance.slots,
};
