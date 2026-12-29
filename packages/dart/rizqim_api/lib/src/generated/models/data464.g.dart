// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data464.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data464 _$Data464FromJson(Map<String, dynamic> json) => Data464(
  slots: (json['slots'] as List<dynamic>)
      .map((e) => Slots10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data464ToJson(Data464 instance) => <String, dynamic>{
  'slots': instance.slots,
};
