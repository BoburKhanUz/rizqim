// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data477.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data477 _$Data477FromJson(Map<String, dynamic> json) => Data477(
  slots: (json['slots'] as List<dynamic>)
      .map((e) => Slots10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data477ToJson(Data477 instance) => <String, dynamic>{
  'slots': instance.slots,
};
