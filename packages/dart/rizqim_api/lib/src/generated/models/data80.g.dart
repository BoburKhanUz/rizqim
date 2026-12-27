// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data80.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data80 _$Data80FromJson(Map<String, dynamic> json) => Data80(
  combos: (json['combos'] as List<dynamic>)
      .map((e) => Combos.fromJson(e as Map<String, dynamic>))
      .toList(),
  fiscalMode: ComboFiscalMode.fromJson(json['fiscal_mode'] as String),
);

Map<String, dynamic> _$Data80ToJson(Data80 instance) => <String, dynamic>{
  'combos': instance.combos,
  'fiscal_mode': instance.fiscalMode,
};
