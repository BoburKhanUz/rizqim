// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data457.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data457 _$Data457FromJson(Map<String, dynamic> json) => Data457(
  slots: (json['slots'] as List<dynamic>)
      .map((e) => Slots10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data457ToJson(Data457 instance) => <String, dynamic>{
  'slots': instance.slots,
};
