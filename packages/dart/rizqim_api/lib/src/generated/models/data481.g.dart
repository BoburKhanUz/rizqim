// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data481.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data481 _$Data481FromJson(Map<String, dynamic> json) => Data481(
  slots: (json['slots'] as List<dynamic>)
      .map((e) => Slots10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data481ToJson(Data481 instance) => <String, dynamic>{
  'slots': instance.slots,
};
