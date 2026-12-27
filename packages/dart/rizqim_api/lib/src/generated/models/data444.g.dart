// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data444.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data444 _$Data444FromJson(Map<String, dynamic> json) => Data444(
  slots: (json['slots'] as List<dynamic>)
      .map((e) => Slots10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data444ToJson(Data444 instance) => <String, dynamic>{
  'slots': instance.slots,
};
