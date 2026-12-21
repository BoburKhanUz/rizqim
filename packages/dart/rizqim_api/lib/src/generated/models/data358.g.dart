// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data358.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data358 _$Data358FromJson(Map<String, dynamic> json) => Data358(
  slots: (json['slots'] as List<dynamic>)
      .map((e) => Slots10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data358ToJson(Data358 instance) => <String, dynamic>{
  'slots': instance.slots,
};
