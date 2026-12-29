// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data466.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data466 _$Data466FromJson(Map<String, dynamic> json) => Data466(
  slots: (json['slots'] as List<dynamic>)
      .map((e) => Slots10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data466ToJson(Data466 instance) => <String, dynamic>{
  'slots': instance.slots,
};
