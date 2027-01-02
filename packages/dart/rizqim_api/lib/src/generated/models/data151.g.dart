// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data151.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data151 _$Data151FromJson(Map<String, dynamic> json) => Data151(
  combos: (json['combos'] as List<dynamic>)
      .map((e) => Combos.fromJson(e as Map<String, dynamic>))
      .toList(),
  fiscalMode: ComboFiscalMode.fromJson(json['fiscal_mode'] as String),
);

Map<String, dynamic> _$Data151ToJson(Data151 instance) => <String, dynamic>{
  'combos': instance.combos,
  'fiscal_mode': instance.fiscalMode,
};
