// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data487.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data487 _$Data487FromJson(Map<String, dynamic> json) => Data487(
  slots: (json['slots'] as List<dynamic>)
      .map((e) => Slots10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data487ToJson(Data487 instance) => <String, dynamic>{
  'slots': instance.slots,
};
