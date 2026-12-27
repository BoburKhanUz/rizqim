// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data440.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data440 _$Data440FromJson(Map<String, dynamic> json) => Data440(
  slots: (json['slots'] as List<dynamic>)
      .map((e) => Slots10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data440ToJson(Data440 instance) => <String, dynamic>{
  'slots': instance.slots,
};
