// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'rows9.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Rows9 _$Rows9FromJson(Map<String, dynamic> json) => Rows9(
  ingredientId: (json['ingredient_id'] as num).toInt(),
  name: json['name'] as String?,
  baseUnit: json['base_unit'] as String?,
  firstCount: json['first_count'] as bool,
  negativeBefore: json['negative_before'] as bool,
  noReceipts: json['no_receipts'] as bool,
  latePostings: (json['late_postings'] as num).toInt(),
  expected: json['expected'] as String,
  counted: json['counted'] as String,
  difference: json['difference'] as String,
  opening: json['opening'] as String?,
  receipts: json['receipts'] as String?,
  theoretical: json['theoretical'] as String?,
  waste: json['waste'] as String?,
  closing: json['closing'] as String?,
  actualUsage: json['actual_usage'] as String?,
  variance: json['variance'] as String?,
  variancePercent: json['variance_percent'] as String?,
  varianceAmount: json['variance_amount'] as String?,
);

Map<String, dynamic> _$Rows9ToJson(Rows9 instance) => <String, dynamic>{
  'ingredient_id': instance.ingredientId,
  'name': instance.name,
  'base_unit': instance.baseUnit,
  'first_count': instance.firstCount,
  'negative_before': instance.negativeBefore,
  'no_receipts': instance.noReceipts,
  'late_postings': instance.latePostings,
  'expected': instance.expected,
  'counted': instance.counted,
  'difference': instance.difference,
  'opening': instance.opening,
  'receipts': instance.receipts,
  'theoretical': instance.theoretical,
  'waste': instance.waste,
  'closing': instance.closing,
  'actual_usage': instance.actualUsage,
  'variance': instance.variance,
  'variance_percent': instance.variancePercent,
  'variance_amount': instance.varianceAmount,
};
