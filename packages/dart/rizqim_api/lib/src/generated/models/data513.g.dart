// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data513.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data513 _$Data513FromJson(Map<String, dynamic> json) => Data513(
  slots: (json['slots'] as List<dynamic>)
      .map((e) => Slots10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data513ToJson(Data513 instance) => <String, dynamic>{
  'slots': instance.slots,
};
