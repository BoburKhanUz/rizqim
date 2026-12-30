// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data488.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data488 _$Data488FromJson(Map<String, dynamic> json) => Data488(
  slots: (json['slots'] as List<dynamic>)
      .map((e) => Slots10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data488ToJson(Data488 instance) => <String, dynamic>{
  'slots': instance.slots,
};
