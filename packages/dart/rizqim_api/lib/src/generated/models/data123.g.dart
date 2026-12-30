// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data123.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data123 _$Data123FromJson(Map<String, dynamic> json) => Data123(
  combos: (json['combos'] as List<dynamic>)
      .map((e) => Combos.fromJson(e as Map<String, dynamic>))
      .toList(),
  fiscalMode: ComboFiscalMode.fromJson(json['fiscal_mode'] as String),
);

Map<String, dynamic> _$Data123ToJson(Data123 instance) => <String, dynamic>{
  'combos': instance.combos,
  'fiscal_mode': instance.fiscalMode,
};
