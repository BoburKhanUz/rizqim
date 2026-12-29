// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data480.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data480 _$Data480FromJson(Map<String, dynamic> json) => Data480(
  slots: (json['slots'] as List<dynamic>)
      .map((e) => Slots10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data480ToJson(Data480 instance) => <String, dynamic>{
  'slots': instance.slots,
};
