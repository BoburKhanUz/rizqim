// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data386.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data386 _$Data386FromJson(Map<String, dynamic> json) => Data386(
  slots: (json['slots'] as List<dynamic>)
      .map((e) => Slots10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data386ToJson(Data386 instance) => <String, dynamic>{
  'slots': instance.slots,
};
